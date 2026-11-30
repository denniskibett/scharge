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
        \App\Services\SettlementRoutes::flush();
        if (! $dryRun) {
            $this->retryLines($client, $onlyCompany);   // account payouts that failed last time
        }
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
            if (\App\Services\SettlementRoutes::active((int) $companyId)) {   // their own accounts per charge / property
                $results[] = $this->sweepSplit($client, (int) $companyId, $slot, $pending, $debitsQ, $feePercent, $minimum, $to, $dryRun);

                continue;
            }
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
            $parts = [];
            $sweep = DB::transaction(function () use (&$processing, &$parts, $companyId, $slot, $pending, $debitsQ, $feePercent, $minimum, $to, $env, $client, &$quoteFailed) {
                if (SharetSweep::where('company_id', $companyId)->where('slot', $slot)->exists()) {
                    return null;   // this slot already ran for this company
                }
                // Lock and recount: a wallet payment made since the first count must not be paid out as well.
                $ids = (clone $pending)->lockForUpdate()->pluck('id');
                $debitIds = $debitsQ ? (clone $debitsQ)->lockForUpdate()->pluck('id') : collect();
                $amounts = SharetPaymentRequest::whereIn('id', $ids)->pluck('amount');
                $split = BillPayments::split((float) $amounts->sum(),
                    (float) \App\Models\BillingPayment::whereIn('id', $debitIds)->sum('amount'), $feePercent, BillPayments::chargesFor($amounts));
                // Rent collection (per property): the processing fee on what was collected for those properties comes off first.
                $parts = \App\Services\SettlementRoutes::allocate($ids);
                $processing = min($split['available'], \App\Services\SettlementRoutes::processingOn($companyId, $parts));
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
                $chargeOn = \App\Services\SettlementRoutes::chargeOn($companyId, $parts);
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

    /**
     * A company with its own accounts (SettlementRoutes): one sweep for the slot, one payout line per account. Each
     * charge's processing fee comes off its own money; unit fees, scharge bills and rent advance instalments come off
     * the rent account first, then the others; every payout carries its own transaction charge. A failed line is
     * paid again at the next slot (retryLines); the collections stay with this sweep.
     */
    private function sweepSplit(SharetClient $client, int $companyId, string $slot, $pending, $debitsQ, float $feePercent, float $minimum, ?array $legacy, bool $dryRun): array
    {
        $env = $client->environment;
        $accounts = DB::table('payout_accounts')->where('company_id', $companyId)->get()->keyBy('id');
        $groupsOf = function (array $parts) use ($companyId, $accounts, $legacy): ?array {
            $groups = [];
            foreach ($parts as $p) {
                $acc = \App\Services\SettlementRoutes::accountFor($companyId, $p['property_id'], $p['charge']);
                $to = $acc && isset($accounts[$acc]) ? \App\Services\SettlementRoutes::destination($accounts[$acc]) : null;
                if (! $to) {   // no account for this charge (or it is incomplete): the company's main destination
                    [$acc, $to] = [null, $legacy];
                }
                if (! $to) {
                    return null;
                }
                $k = $acc ?? 0;
                $groups[$k] ??= ['account' => $acc, 'label' => $acc ? $accounts[$acc]->label : 'Main account', 'to' => $to, 'parts' => [], 'gross' => 0.0, 'charges' => []];
                $groups[$k]['parts'][] = $p;
                $groups[$k]['gross'] = round($groups[$k]['gross'] + $p['amount'], 2);
                $groups[$k]['charges'][$p['charge']] = round(($groups[$k]['charges'][$p['charge']] ?? 0) + $p['amount'], 2);
            }
            // Deductions come off the rent account first, then the biggest.
            uasort($groups, fn ($a, $b) => [($b['charges']['rent'] ?? 0), $b['gross']] <=> [($a['charges']['rent'] ?? 0), $a['gross']]);

            return $groups;
        };
        if ($dryRun) {
            $groups = $groupsOf(\App\Services\SettlementRoutes::allocate((clone $pending)->pluck('id')));

            return $groups === null ? ['company_id' => $companyId, 'status' => 'skipped', 'message' => 'A charge has no settlement account and there is no main destination']
                : ['company_id' => $companyId, 'status' => 'would_pay', 'net' => round(array_sum(array_column($groups, 'gross')), 2), 'message' => count($groups).' accounts: '.implode(', ', array_column($groups, 'label'))];
        }
        $why = null;
        $sweep = DB::transaction(function () use ($client, $companyId, $slot, $pending, $debitsQ, $feePercent, $minimum, $env, $groupsOf, &$why) {
            if (SharetSweep::where('company_id', $companyId)->where('slot', $slot)->exists()) {
                $why = "Slot {$slot} already swept";

                return null;
            }
            $ids = (clone $pending)->lockForUpdate()->pluck('id');
            $debitIds = $debitsQ ? (clone $debitsQ)->lockForUpdate()->pluck('id') : collect();
            $groups = $groupsOf(\App\Services\SettlementRoutes::allocate($ids));
            if ($groups === null) {
                $why = 'A charge has no settlement account and there is no main destination';

                return null;
            }
            $flat = ! \App\Services\Settlement::chargesEnabled();
            foreach ($groups as &$g) {
                $g['fee'] = $flat ? round($g['gross'] * $feePercent / 100, 2) : 0.0;
                $g['processing'] = \App\Services\SettlementRoutes::processingOn($companyId, $g['parts']);
                $g['available'] = max(0.0, floor($g['gross'] - $g['fee'] - $g['processing']));
                $g['deducted'] = 0.0;
            }
            unset($g);
            $total = array_sum(array_column($groups, 'available'));
            // Unit fees (per unit per month properties), bills already paid from the wallet, unpaid scharge bills, advance.
            [$unitFee, $unitRows] = \App\Services\Settlement::unitFees($companyId, $ids);
            $unitFee = min($unitFee, $total);
            $walletDebits = min((float) \App\Models\BillingPayment::whereIn('id', $debitIds)->sum('amount'), $total - $unitFee);
            $room = max(0.0, $total - $unitFee - $walletDebits);
            $bills = app(BillPayments::class)->deductFromCollections($companyId, $env, $room);
            $advance = \App\Services\RentAdvance::deductFromCollections($companyId, max(0.0, $room - $bills['total']));
            $left = round($unitFee + $walletDebits + $bills['total'] + $advance, 2);
            foreach ($groups as &$g) {   // rent account first
                $take = min($g['available'], $left);
                $g['deducted'] = $take;
                $left = round($left - $take, 2);
            }
            unset($g);
            foreach ($groups as &$g) {
                $payable = max(0.0, floor($g['available'] - $g['deducted']));
                $g['charge'] = 0.0;
                if ($payable >= 1 && \App\Services\SettlementRoutes::chargeOn($companyId, $g['parts'])) {
                    $q = \App\Services\Settlement::payoutCharge($client, $g['to'], $payable);
                    if ($q === null) {
                        $why = 'Sharet could not quote the transaction charge; tries again next slot';

                        return false;   // rolls back the deductions
                    }
                    $g['charge'] = min($payable, $q['charge']);
                }
                $g['net'] = max(0.0, floor($payable - $g['charge']));
            }
            unset($g);
            $net = array_sum(array_column($groups, 'net'));
            if ($net < $minimum && $bills['total'] < 1 && $advance < 1) {
                $why = "Below the KES {$minimum} minimum; rolls over";

                return false;
            }
            $sweep = SharetSweep::create([
                'company_id' => $companyId, 'slot' => $slot, 'gross' => round(array_sum(array_column($groups, 'gross')), 2),
                'fee' => round(array_sum(array_map(fn ($g) => $g['fee'] + $g['processing'] + $g['charge'], $groups)), 2), 'net' => $net,
                'destination' => ['split' => count($groups), 'accounts' => array_values(array_column($groups, 'label'))], 'status' => 'paying', 'requests_count' => $ids->count(),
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
            foreach ($groups as $g) {
                DB::table('sharet_sweep_lines')->insert([
                    'sweep_id' => $sweep->id, 'company_id' => $companyId, 'payout_account_id' => $g['account'], 'label' => $g['label'], 'charges' => json_encode($g['charges']),
                    'gross' => $g['gross'], 'fee' => round($g['fee'] + $g['processing'] + $g['charge'], 2), 'deducted' => $g['deducted'], 'net' => $g['net'],
                    'destination' => json_encode($g['to']), 'status' => $g['net'] < 1 ? 'paid' : 'paying', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            return $sweep;
        });
        if (! $sweep) {
            return ['company_id' => $companyId, 'status' => 'skipped', 'message' => $why];
        }
        foreach (DB::table('sharet_sweep_lines')->where('sweep_id', $sweep->id)->where('status', 'paying')->get() as $line) {
            $this->payLine($client, $line, $slot);
        }
        $this->settleStatus($sweep->fresh());
        $sweep = $sweep->fresh();

        return ['company_id' => $companyId, 'status' => $sweep->status, 'net' => (float) $sweep->net, 'message' => DB::table('sharet_sweep_lines')->where('sweep_id', $sweep->id)->count().' account payouts'];
    }

    /** Send one account's payout (and record what Sharet said). */
    private function payLine(SharetClient $client, object $line, string $slot): void
    {
        $attempt = (int) $line->attempts + 1;
        try {
            $res = $client->post('/payments', [
                'amount' => number_format((float) $line->net, 2, '.', ''),
                'to' => json_decode((string) $line->destination, true),
                'reference' => mb_substr("scharge payout {$slot} {$line->label}", 0, 100),
            ], "scharge-sweep-{$line->company_id}-{$line->sweep_id}-{$line->id}-{$attempt}");
            $payment = $res->successful() ? (array) $res->json() : ['status' => 'failed', 'failure' => $res->json('detail') ?? $res->json('title') ?? ('HTTP '.$res->status())];
        } catch (\Throwable $e) {
            report($e);
            $payment = ['status' => 'failed', 'failure' => 'Could not reach Sharet'];
        }
        DB::table('sharet_sweep_lines')->where('id', $line->id)->update(['attempts' => $attempt, 'updated_at' => now()]);
        $this->recordLine($line->id, $payment);
    }

    /** Apply a Sharet payment object to one account payout, then update its sweep. */
    public function recordLine(int $lineId, array $payment): void
    {
        $status = match ($payment['status'] ?? null) {
            'paid' => 'paid',
            'paying' => 'paying',
            default => 'failed',
        };
        $line = DB::table('sharet_sweep_lines')->where('id', $lineId)->first();
        if (! $line) {
            return;
        }
        DB::table('sharet_sweep_lines')->where('id', $lineId)->update([
            'status' => $status, 'sharet_payment_id' => $payment['id'] ?? $line->sharet_payment_id, 'updated_at' => now(),
            'failure' => $status === 'failed' ? mb_substr((string) (is_array($payment['failure'] ?? null) ? json_encode($payment['failure']) : ($payment['failure'] ?? 'Payout failed')), 0, 250) : null,
        ]);
        if ($status === 'failed') {
            Log::warning('Sharet account payout failed; retried next slot', ['line_id' => $lineId, 'sweep_id' => $line->sweep_id, 'company_id' => $line->company_id]);
        }
        if ($sweep = SharetSweep::find($line->sweep_id)) {
            $this->settleStatus($sweep);
        }
    }

    /** A split sweep is paid when every account payout is; failed lines wait for the next slot. */
    private function settleStatus(SharetSweep $sweep): void
    {
        $statuses = DB::table('sharet_sweep_lines')->where('sweep_id', $sweep->id)->pluck('status');
        $status = $statuses->every(fn ($s) => $s === 'paid') ? 'paid' : ($statuses->contains('paying') ? 'paying' : 'partial');
        $was = $sweep->status;
        $sweep->update(['status' => $status, 'failure' => $status === 'partial' ? 'Some account payouts failed; retried next slot' : null]);
        if ($status === 'paid' && $was !== 'paid') {
            self::notify($sweep->fresh());
        }
    }

    /** Account payouts that failed: try again (each slot, up to 12 times). */
    private function retryLines(SharetClient $client, ?int $onlyCompany = null): void
    {
        if (! \App\Services\SettlementRoutes::installed()) {
            return;
        }
        $lines = DB::table('sharet_sweep_lines')->where('status', 'failed')->where('attempts', '<', 12)
            ->when($onlyCompany, fn ($q) => $q->where('company_id', $onlyCompany))->get();
        foreach ($lines as $line) {
            $this->payLine($client, $line, 'retry');
        }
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
        $split = \App\Services\SettlementRoutes::installed() ? DB::table('sharet_sweep_lines')->where('sweep_id', $sweep->id)->get() : collect();
        if ($split->isNotEmpty()) {
            foreach ($split as $l) {
                $lines[] = 'Settled to '.$l->label.' ('.\App\Support\CompanyLedger::destinationLabel((array) json_decode((string) $l->destination, true)).'): '.$kes($l->net);
            }
            $to = $split->count().' accounts';
        } else {
            $lines[] = 'Settled to '.$to.': '.$kes($sweep->net);
        }
        try {
            \Illuminate\Support\Facades\Mail::raw("Your rent collections were settled.\n\n".implode("\n", $lines)."\n\nEvery line is on your Billing page: ".rtrim((string) config('app.url'), '/')."/billing",
                fn ($m) => $m->to($admins)->subject('scharge: '.$kes($sweep->net).' settled to '.$to));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
