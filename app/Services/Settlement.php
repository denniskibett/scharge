<?php

namespace App\Services;

use App\Support\Packages;
use Illuminate\Support\Facades\DB;

/** Settlement rules (config/settlement.php): who collects on scharge's rails, and the per-payment transaction charge. */
class Settlement
{
    /** White label (Jina Lako, or Kila Kitu with their own brand set up) keeps collecting on its own Paybill. */
    public static function ownRails(int $companyId): bool
    {
        $pkg = Packages::forCompany($companyId);
        if ($pkg['mode'] === 'build' && $pkg['key'] === 'white_label') {
            return true;
        }
        if ($pkg['mode'] === 'all_in') {
            return \Illuminate\Support\Facades\Schema::hasTable('company_brands') && DB::table('company_brands')->where('company_id', $companyId)->exists();
        }

        return false;
    }

    /** Does this company's money go straight to its own Paybill (own Daraja) instead of scharge's rails? */
    public static function collectsOwn(int $companyId): bool
    {
        if (! Integrations::daraja($companyId)) {
            return false;
        }

        if (self::ownRails($companyId)) {
            return true;
        }

        return ! config('settlement.rails_for_all') && ! self::moved($companyId);
    }

    /** Per-company settlement state staff set on System › Money (company_integrations provider settlement). */
    public static function state(int $companyId): ?\App\Models\CompanyIntegration
    {
        return \App\Models\CompanyIntegration::where('company_id', $companyId)->where('provider', 'settlement')->first();
    }

    /** Staff moved this own-Paybill client onto scharge's rails (after telling them). */
    public static function moved(int $companyId): bool
    {
        return (bool) self::state($companyId)?->get('moved_at');
    }

    /** Staff put this client on cash (System › Money): tenants pay rent and water in cash, recorded in scharge; nothing is settled. The client's scharge bill is unaffected. */
    public static function onCash(int $companyId): bool
    {
        return (bool) self::state($companyId)?->get('cash_at');
    }

    public static function mark(int $companyId, array $values, ?int $userId): void
    {
        $row = \App\Models\CompanyIntegration::firstOrNew(['company_id' => $companyId, 'provider' => 'settlement']);
        $row->mergeCredentials($values);
        $row->enabled = true;
        $row->updated_by = $userId;
        $row->save();
    }

    /** Is this hour (Nairobi) a settlement slot? Inside the day's hours, every sweep_every_hours from the opening hour. */
    public static function isSlot(?\Illuminate\Support\Carbon $at = null): bool
    {
        $at = ($at ?? now())->copy()->tz('Africa/Nairobi');
        [$from, $to] = config('settlement.hours.'.$at->dayOfWeekIso) ?? [null, null];
        if ($from === null || $to === null) {
            return false;
        }
        $every = max(1, (int) config('settlement.sweep_every_hours', 2));

        return $at->hour >= (int) $from && $at->hour <= (int) $to && ($at->hour - (int) $from) % $every === 0;
    }

    /** Is scharge collecting and settling this client's money (our rails, not on cash, not their own Paybill, destination set)? */
    public static function onRails(int $companyId): bool
    {
        if (self::onCash($companyId) || self::collectsOwn($companyId)) {
            return false;
        }
        if (SettlementRoutes::active($companyId)) {   // their own accounts per charge / property
            return true;
        }
        $row = \App\Models\CompanyIntegration::where('company_id', $companyId)->where('provider', 'sharet_payouts')->first();

        return $row && $row->get('mode', 'rail') === 'rail' && self::destinationSet($companyId);
    }

    /**
     * How a client on our rails pays scharge, from collections: 'collection' (processing fee % of everything collected)
     * or 'subscription' (per-unit monthly fee for units that paid that month). Null when not on our rails (billed by invoice).
     */
    public static function pricing(int $companyId): ?string
    {
        if (! config('settlement.processing.enabled') || ! self::onRails($companyId)) {
            return null;
        }
        $chosen = self::state($companyId)?->get('pricing');

        return in_array($chosen, ['collection', 'subscription'], true) ? $chosen : (config('settlement.processing.default_pricing') === 'subscription' ? 'subscription' : 'collection');
    }

    /** Does this client pay by collection (processing fee on everything collected) instead of a per-unit subscription? */
    public static function collectionPricing(int $companyId): bool
    {
        return self::pricing($companyId) === 'collection';
    }

    /** The client's per-unit monthly fee (staff price or agreed price, plus their package per unit). */
    public static function unitRate(int $companyId): float
    {
        $co = \App\Models\Company::withoutGlobalScopes()->find($companyId);
        $agreed = in_array($co?->crm_profile['negotiated']['status'] ?? null, ['agreed', 'approved'], true) ? (float) $co->crm_profile['negotiated']['price'] : null;
        $price = $co?->price_per_unit !== null ? (float) $co->price_per_unit : (float) ($agreed ?? 0);
        $pkg = \App\Support\Packages::forCompany($companyId);

        return round($price + (float) $pkg['bundle_per_unit'] + (float) $pkg['addon_per_unit'], 2);
    }

    /**
     * Subscription clients: the per-unit fee for units in these payments that have not paid it this month (Nairobi
     * month of the payment). Returns [total, rows to record]; rows are inserted by the sweep with its id.
     *
     * @return array{0: float, 1: array<int, array{company_id: int, unit_id: int, month: string, amount: float}>}
     */
    public static function unitFees(int $companyId, iterable $requestIds): array
    {
        if (self::pricing($companyId) === null || ! \Illuminate\Support\Facades\Schema::hasTable('unit_fee_charges') || ($rate = self::unitRate($companyId)) <= 0) {
            return [0.0, []];
        }
        $rows = [];
        foreach (\Illuminate\Support\Facades\DB::table('sharet_payment_requests')->whereIn('id', collect($requestIds)->all())->get(['id', 'invoice_id', 'tenant_id', 'paid_at']) as $r) {
            $unit = $r->invoice_id ? \Illuminate\Support\Facades\DB::table('invoices')->join('tenancies', 'tenancies.id', '=', 'invoices.tenancy_id')->where('invoices.id', $r->invoice_id)->value('tenancies.unit_id') : null;
            $unit ??= $r->tenant_id ? \Illuminate\Support\Facades\DB::table('tenancies')->where('tenant_id', $r->tenant_id)->orderByDesc('id')->value('unit_id') : null;
            if (! $unit) {
                continue;
            }
            // Only units on properties that pay per unit per month (a property can be on rent collection instead).
            $property = \Illuminate\Support\Facades\DB::table('units')->where('id', $unit)->value('property_id');
            if (SettlementRoutes::propertyPricing($companyId, $property ? (int) $property : null) !== 'subscription') {
                continue;
            }
            $month = \Illuminate\Support\Carbon::parse($r->paid_at ?? now())->tz('Africa/Nairobi')->format('Y-m');
            $key = $unit.'|'.$month;
            if (isset($rows[$key]) || \Illuminate\Support\Facades\DB::table('unit_fee_charges')->where('unit_id', $unit)->where('month', $month)->exists()) {
                continue;
            }
            $rows[$key] = ['company_id' => $companyId, 'unit_id' => (int) $unit, 'month' => $month, 'amount' => $rate];
        }

        return [round(array_sum(array_column($rows, 'amount')), 2), array_values($rows)];
    }

    public static function processingPercent(): float
    {
        return (float) config('settlement.processing.percent', 0.75);
    }

    /** The processing fee on this much rent collected (0 when the client is not on collection pricing). */
    public static function processingFee(int $companyId, float $gross): float
    {
        return self::collectionPricing($companyId) ? round($gross * self::processingPercent() / 100, 2) : 0.0;
    }

    /** Has the client said where to settle them (Integrations › Rent collection & payouts)? */
    public static function destinationSet(int $companyId): bool
    {
        $row = \App\Models\CompanyIntegration::where('company_id', $companyId)->where('provider', 'sharet_payouts')->first();

        return $row && \App\Services\Sharet\SharetPayouts::destination($row) !== null;
    }

    public static function chargesEnabled(): bool
    {
        return (bool) config('settlement.charges.enabled', false);
    }

    /**
     * The transaction charge on one settlement payout: Sharet's real cost to send it (quote API) plus our markup; half,
     * priced off the M-Pesa equivalent, when it goes to the client's own Sharet business account. Null when Sharet could
     * not quote (the sweep then waits for the next slot rather than guess).
     *
     * @return array{cost: float, charge: float, sharet_business: bool}|null
     */
    public static function payoutCharge(\App\Services\Sharet\SharetClient $client, array $to, float $amount): ?array
    {
        if ($amount < 1) {
            return ['cost' => 0.0, 'charge' => 0.0, 'sharet_business' => false];
        }
        $sharet = ($to['type'] ?? null) === 'sharet';
        $quoteTo = $sharet ? ['type' => 'mpesa', 'phone' => '254700000000'] : $to;
        try {
            $res = $client->post('/quotes', ['amount' => number_format(floor($amount), 2, '.', ''), 'to' => $quoteTo]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
        if (! $res->successful() || $res->json('total') === null) {
            return null;
        }
        $cost = round((float) $res->json('total') - (float) $res->json('amount'), 2);
        $charge = $cost * (1 + (float) config('settlement.charges.markup_percent', 50) / 100);
        if ($sharet) {
            $charge *= (float) config('settlement.charges.sharet_business_share', 0.5);
        }

        return ['cost' => $sharet ? 0.0 : $cost, 'charge' => (float) ceil($charge), 'sharet_business' => $sharet];
    }
}
