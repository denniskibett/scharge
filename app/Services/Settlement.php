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

        return ! config('settlement.rails_for_all') || self::ownRails($companyId);
    }

    /** Per-payment charges apply only once Sharet's real rate card is in (no charging on placeholder costs). */
    public static function chargesEnabled(): bool
    {
        return (bool) config('settlement.charges.enabled', false) && (bool) config('settlement.charges.rate_card_confirmed', false);
    }

    /** Sharet Pay's network cost for one collection of this amount (rate card bands). */
    public static function networkCost(float $amount): float
    {
        foreach ((array) config('settlement.charges.network_cost', []) as [$upTo, $cost]) {
            if ($upTo === null || $amount <= $upTo) {
                return (float) $cost;
            }
        }

        return 0.0;
    }

    /** The landlord's transaction charge for one collection: network cost plus our markup. */
    public static function charge(float $amount): float
    {
        return round(self::networkCost($amount) * (1 + (float) config('settlement.charges.markup_percent', 50) / 100), 2);
    }

    /** Total charges for a set of collection amounts. */
    public static function charges(iterable $amounts): float
    {
        $sum = 0.0;
        foreach ($amounts as $a) {
            $sum += self::charge((float) $a);
        }

        return round($sum, 2);
    }
}
