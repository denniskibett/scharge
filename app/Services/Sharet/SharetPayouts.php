<?php

namespace App\Services\Sharet;

use App\Models\CompanyIntegration;
use App\Models\SharetPaymentRequest;
use App\Models\SharetSweep;
use App\Services\Integrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rail-mode sweeps: rent paid into scharge's Sharet wallet is settled to each landlord company every
 * config('settlement.sweep_every_hours') hours (or at once with Settle now), after taking, from the collections:
 * the per-payment transaction charges (network cost + markup, Settlement) or the old flat fee %, and any unpaid scharge
 * bill (BillPayments::deductFromCollections). One sweep per company per slot (unique company_id + slot), so a re-run
 * cannot pay twice.
 */
class SharetPayouts
{
    /** Sharet `to` object for a company's payout settings, or null when incomplete. */
    public static function destination(?CompanyIntegration $settings): ?array
    {
        if (! $settings) {
            return null;
        }
        $g = fn ($k) => $settings->get($k);

        $to = match ($g('payout_type')) {
            'mpesa' => ['type' => 'mpesa', 'phone' => $g('phone')],
            'paybill' => ['type' => 'paybill', 'paybill' => $g('paybill'), 'account' => $g('account')],
            'till' => ['type' => 'till', 'till' => $g('till')],
            'sharet' => ['type' => 'sharet', 'sharet_id' => $g('sharet_account')],
            'bank' => ['type' => 'bank', 'bank' => $g('bank'), 'account' => $g('bank_account')],
            'absa' => ($absa = Integrations::for($settings->company_id, 'absa_bank'))
                ? ['type' => 'bank', 'bank' => 'absa', 'account' => $absa->get('account_number')]
                : null,
            default => null,
        };

        return $to && ! in_array(null, $to, true) && ! in_array('', $to, true) ? $to : null;
    }

    /** @return array<int, array{company_id:int, status:string, net?:float, message?:string}> */
    public function sweep(?string $slot = null, bool $dryRun = false, ?int $onlyCompany = null): array
    {
        $platform = Integrations::sharet();
        if (! $platform) {
            return [['company_id' => 0, 'status' => 'skipped', 'message' => 'Sharet is not configured']];
        }
        $client = SharetClient::fromIntegration($platform);
        $slot ??= now('Africa/Nairobi')->format('Y-m-d\TH');
        $feePercent = (float) $platform->get('fee_percent', config('sharet.fee_percent'));
        $minimum = (float) $platform->get('sweep_minimum', config('sharet.sweep_minimum'));
        $results = [];

        $companyIds = SharetPaymentRequest::where('mode', 'rail')->where('status', 'paid')->whereNull('sweep_id')
            ->where('environment', $client->environment)->whereNotNull('company_id')
            ->when($onlyCompany, fn ($q) => $q->where('company_id', $onlyCompany))
            ->distinct()->pluck('company_id');

        foreach ($companyIds as $companyId) {
            if (\App\Services\Settlement::onCash((int) $companyId)) {   // staff put them on cash (System › Money): nothing is settled
                $results[] = ['company_id' => $companyId, 'status' => 'skipped', 'message' => 'On cash'];

                continue;
            }
            $settings = Integrations::for($companyId, 'sharet_payouts');
            $to = self::destination($settings);
            $pending = BillPayments::unsweptCollections($companyId, $client->environment);
            $debitsQ = BillPayments::installed() ? BillPayments::unsweptDebits($companyId, $client->environment) : null;
            // Sharet pays whole shillings: round the payout down, the cents stay with the fee. Bills the company paid from
            // its scharge wallet (BillPayments) come off this payout.
            $amounts = (clone $pending)->pluck('amount');
            ['gross' => $gross, 'fee' => $fee, 'debits' => $debits, 'available' => $net] = BillPayments::split((float) $amounts->sum(), (float) ($debitsQ?->sum('amount') ?? 0), $feePercent, BillPayments::chargesFor($amounts));

            if (! $to) {
                $results[] = ['company_id' => $companyId, 'status' => 'skipped', 'message' => 'No payout destination set'];

                continue;
            }
            $owing = BillPayments::installed() && config('settlement.deduct_subscription') ? self::owing($companyId) : 0.0;
            if ($net < $minimum && $owing < 1) {
                $results[] = ['company_id' => $companyId, 'status' => 'skipped', 'net' => $net, 'message' => "Below the KES {$minimum} minimum; rolls over"];

                continue;
            }
            if ($dryRun) {
                $results[] = ['company_id' => $companyId, 'status' => 'would_pay', 'net' => $net, 'message' => "gross {$gross}, fee {$fee}".($debits ? ", bills paid from wallet {$debits}" : '')];

                continue;
            }

            $env = $client->environment;
            $quoteFailed = false;
            $processing = 0.0;
            $sweep = DB::transaction(function () use (&$processing, $companyId, $slot, $pending, $debitsQ, $feePercent, $minimum, $to, $env, $client, &$quoteFailed) {
                if (SharetSweep::where('company_id', $companyId)->where('slot', $slot)->exists()) {
                    return null;   // this slot already ran for this company
                }
                // Lock and recount: a wallet payment made since the first count must not be paid out as well.
                $ids = (clone $pending)->lockForUpdate()->pluck('id');
                $debitIds = $debitsQ ? (clone $debitsQ)->lockForUpdate()->pluck('id') : collect();
                $amounts = SharetPaymentRequest::whereIn('id', $ids)->pluck('amount');
                $split = BillPayments::split((float) $amounts->sum(),
                    (float) \App\Models\BillingPayment::whereIn('id', $debitIds)->sum('amount'), $feePercent, BillPayments::chargesFor($amounts));
                // Collection pricing (no per-unit subscription): the processing fee on the rent collected comes off first.
                $processing = min($split['available'], \App\Services\Settlement::processingFee($companyId, (float) $split['gross']));
                // Subscription clients: the per-unit fee for each unit that paid, once a month.
                [$unitFee, $unitRows] = \App\Services\Settlement::unitFees($companyId, $ids);
                $unitFee = min(max(0.0, $split['available'] - $processing), $unitFee);
                $processing = round($processing + $unitFee, 2);
                $split['available'] = max(0.0, floor($split['available'] - $processing));
                // The scharge subscription comes off the month's first collections until it is covered (part payments allowed).
                $payable = max(0.0, floor($split['available'] - (float) app(BillPayments::class)->previewDeduction($companyId, $split['available'])));
                // A rent advance instalment that is due comes off next (RentAdvance), before the transaction charge.
                $payable = max(0.0, $payable - min($payable, \App\Services\RentAdvance::dueNow($companyId)));
                // The transaction charge on this payout: Sharet's real cost (quote API) + our markup; half to a Sharet business account.
                $charge = 0.0;
                $chargeOn = \App\Services\Settlement::chargesEnabled() && (! \App\Services\Settlement::collectionPricing($companyId) || config('settlement.processing.add_transaction_charge'));
                if ($chargeOn && $payable >= 1) {   // rent collection: the processing fee covers it
                    $q = \App\Services\Settlement::payoutCharge($client, $to, $payable);
                    if ($q === null) {
                        $quoteFailed = true;

                        return false;   // Sharet could not price it: wait for the next slot rather than guess
                    }
                    $charge = min($payable, $q['charge']);
                }
                $bills = app(BillPayments::class)->deductFromCollections($companyId, $env, $split['available']);
                $advance = \App\Services\RentAdvance::deductFromCollections($companyId, $split['available'] - $bills['total']);
                $net = max(0.0, floor($split['available'] - $bills['total'] - $advance - $charge));
                if ($net < $minimum && $bills['total'] < 1 && $advance < 1) {
                    return false;   // (the transaction rolls back, so nothing was taken)
                }
                $sweep = SharetSweep::create([
                    'company_id' => $companyId, 'slot' => $slot, 'gross' => $split['gross'], 'fee' => round($split['fee'] + $processing + $charge, 2), 'net' => $net,
                    'destination' => $to, 'status' => 'paying',
                ]);
                SharetPaymentRequest::whereIn('id', $ids)->update(['sweep_id' => $sweep->id]);
                foreach ($unitRows as $u) {
                    DB::table('unit_fee_charges')->insert($u + ['sweep_id' => $sweep->id, 'created_at' => now(), 'updated_at' => now()]);
                }
                if ($advance > 0) {
                    DB::table('rent_advance_repayments')->where('company_id', $companyId)->whereNull('sweep_id')->update(['sweep_id' => $sweep->id]);
                }
                $debitIds = $debitIds->merge(collect($bills['rows'])->pluck('id'));
                if ($debitIds->isNotEmpty()) {
                    \App\Models\BillingPayment::whereIn('id', $debitIds)->update(['sweep_id' => $sweep->id]);
                }
                $sweep->update(['requests_count' => $ids->count()]);

                return $sweep;
            });

            if (! $sweep) {
                $results[] = ['company_id' => $companyId, 'status' => 'skipped', 'message' => $quoteFailed ? 'Sharet could not quote the transaction charge; tries again next slot' : ($sweep === false ? "Below the KES {$minimum} minimum; rolls over" : "Slot {$slot} already swept")];

                continue;
            }
            $net = (float) $sweep->net;
            if ($net < 1) {   // everything went to the scharge bill: nothing to pay out
                $this->record($sweep, ['status' => 'paid']);
                $results[] = ['company_id' => $companyId, 'status' => 'paid', 'net' => 0.0, 'message' => 'All collections went to the scharge bill'];

                continue;
            }

            $res = $client->post('/payments', [
                'amount' => number_format($net, 2, '.', ''),
                'to' => $to,
                'reference' => "scharge rent payout {$slot}",
            ], "scharge-sweep-{$companyId}-{$slot}");

            $this->record($sweep, $res->successful() ? $res->json() : ['status' => 'failed', 'failure' => $res->json('detail') ?? $res->json('title') ?? ('HTTP '.$res->status())]);
            $results[] = ['company_id' => $companyId, 'status' => $sweep->fresh()->status, 'net' => $net, 'message' => $sweep->fresh()->failure];
        }

        return $results;
    }

    /** Apply a Sharet payment object (from the payout call or a payment.* webhook) to a sweep. */
    public function record(SharetSweep $sweep, array $payment): void
    {
        $status = match ($payment['status'] ?? null) {
            'paid' => 'paid',
            'paying' => 'paying',
            default => 'failed',
        };
        $failure = $status === 'failed' ? mb_substr((string) (is_array($payment['failure'] ?? null) ? json_encode($payment['failure']) : ($payment['failure'] ?? 'Payout failed')), 0, 250) : null;

        $was = $sweep->status;
        $sweep->update(['status' => $status, 'sharet_payment_id' => $payment['id'] ?? $sweep->sharet_payment_id, 'failure' => $failure]);
        if ($status === 'paid' && $was !== 'paid') {
            self::notify($sweep->fresh());
        }

        if ($status === 'failed') {
            // Release the collections so the next sweep tries again.
            SharetPaymentRequest::where('sweep_id', $sweep->id)->update(['sweep_id' => null]);
            if (BillPayments::installed()) {
                \App\Models\BillingPayment::where('sweep_id', $sweep->id)->update(['sweep_id' => null]);
            }
            // Unit fees taken from this settlement are given back too (the units are charged on the next one).
            if (\Illuminate\Support\Facades\Schema::hasTable('unit_fee_charges')) {
                DB::table('unit_fee_charges')->where('sweep_id', $sweep->id)->delete();
            }
            // Advance instalments taken from this settlement are given back: they come off the next one instead.
            if (\App\Services\RentAdvance::installed()) {
                foreach (DB::table('rent_advance_repayments')->where('sweep_id', $sweep->id)->get() as $rp) {
                    $repaid = (float) DB::table('rent_advances')->where('id', $rp->rent_advance_id)->value('repaid');
                    DB::table('rent_advances')->where('id', $rp->rent_advance_id)->update(['repaid' => max(0, round($repaid - (float) $rp->amount, 2)), 'status' => 'disbursed', 'repaid_at' => null, 'updated_at' => now()]);
                }
                DB::table('rent_advance_repayments')->where('sweep_id', $sweep->id)->delete();
            }
            Log::warning('Sharet sweep payout failed', ['sweep_id' => $sweep->id, 'company_id' => $sweep->company_id, 'failure' => $failure]);
        }
    }

    /** What the company still owes scharge on unpaid KES bills (after part payments). */
    public static function owing(int $companyId): float
    {
        $bills = DB::table('subscription_invoices as i')->join('company_subscriptions as s', 's.id', '=', 'i.company_subscription_id')
            ->where('s.company_id', $companyId)->whereIn('i.status', ['pending', 'failed'])->pluck('i.amount', 'i.id');
        if ($bills->isEmpty()) {
            return 0.0;
        }
        $paid = \App\Models\BillingPayment::whereIn('subscription_invoice_id', $bills->keys())->where('status', 'paid')->sum('amount');

        return max(0.0, round((float) $bills->sum() - (float) $paid, 2));
    }

    /** Email the company's admins what was settled and what came off (config settlement.notify). */
    public static function notify(SharetSweep $sweep): void
    {
        if (! config('settlement.notify')) {
            return;
        }
        $admins = DB::table('users')->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('users.company_id', $sweep->company_id)->whereIn('roles.name', ['admin', 'accountant'])->whereNotNull('users.email')->pluck('users.email')->unique()->all();
        if (! $admins) {
            return;
        }
        $bills = BillPayments::installed() ? (float) \App\Models\BillingPayment::where('sweep_id', $sweep->id)->sum('amount') : 0.0;
        $kes = fn ($v) => 'KES '.number_format((float) $v);
        $to = \App\Support\CompanyLedger::destinationLabel((array) $sweep->destination);
        $lines = [
            'Collected: '.$kes($sweep->gross).' ('.$sweep->requests_count.' payment'.($sweep->requests_count == 1 ? '' : 's').')',
            (\App\Services\Settlement::chargesEnabled() ? 'Transaction charge and fees for this settlement: ' : 'scharge fee: ').$kes($sweep->fee)
                .(\App\Services\Settlement::collectionPricing((int) $sweep->company_id) ? ' (includes the '.rtrim(rtrim(number_format(\App\Services\Settlement::processingPercent(), 2), '0'), '.').'% processing fee; no monthly subscription)' : ''),
        ];
        if ($bills > 0) {
            $lines[] = 'scharge subscription: '.$kes($bills);
        }
        $adv = \App\Services\RentAdvance::installed() ? (float) DB::table('rent_advance_repayments')->where('sweep_id', $sweep->id)->sum('amount') : 0.0;
        if ($adv > 0) {
            $lines[] = 'Rent advance instalment: '.$kes($adv);
        }
        $lines[] = 'Settled to '.$to.': '.$kes($sweep->net);
        try {
            \Illuminate\Support\Facades\Mail::raw("Your rent collections were settled.\n\n".implode("\n", $lines)."\n\nEvery line is on your Billing page: ".rtrim((string) config('app.url'), '/')."/billing",
                fn ($m) => $m->to($admins)->subject('scharge: '.$kes($sweep->net).' settled to '.$to));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
