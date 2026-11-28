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
