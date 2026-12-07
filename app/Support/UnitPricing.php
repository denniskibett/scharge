<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * scharge's monthly fee for a company: units in use at the full price per unit; vacant units at a discount that grows
 * with how long the company has been a client (owner, 24 Nov 2026): none for the first 6 months, 25% off from month 7,
 * 50% off from the first anniversary (config billing.vacant_discounts). Used by the first bill and the staff price box.
 */
class UnitPricing
{
    /** When the company became a client: its first subscription, else when the company was created. */
    public static function clientSince(int $companyId): ?Carbon
    {
        if (Schema::hasTable('company_subscriptions')) {
            $col = Schema::hasColumn('company_subscriptions', 'starts_at') ? 'COALESCE(starts_at, created_at)' : 'created_at';
            $at = DB::table('company_subscriptions')->where('company_id', $companyId)->selectRaw("MIN($col) as at")->value('at');
            if ($at) {
                return Carbon::parse($at);
            }
        }
        $at = DB::table('companies')->where('id', $companyId)->value('created_at');

        return $at ? Carbon::parse($at) : null;
    }

    /** The vacant-unit discount (%) for a client who started on $since, on the date $at. */
    public static function vacantDiscount(?Carbon $since, ?Carbon $at = null): float
    {
        if (! $since) {
            return 0.0;
        }
        $at = ($at ?? now())->copy()->startOfDay();
        $pct = 0.0;
        foreach (self::schedule() as $after => $discount) {
            if ($since->copy()->startOfDay()->addMonthsNoOverflow($after)->lte($at)) {
                $pct = $discount;
            }
        }

        return $pct;
    }

    /** @return array<int, float> months as a client => % off vacant units, ascending */
    public static function schedule(): array
    {
        $s = array_map('floatval', (array) config('billing.vacant_discounts', [6 => 25, 12 => 50]));
        ksort($s);

        return $s;
    }

    /** Units in use and vacant units (status 'vacant'), through the company's properties or the unit's own company_id. */
    public static function unitCounts(int $companyId, array $except = []): array
    {
        $rows = DB::table('units')->where(function ($q) use ($companyId) {
            $q->whereIn('property_id', DB::table('properties')->where('company_id', $companyId)->select('id'));
            if (Schema::hasColumn('units', 'company_id')) {
                $q->orWhere('company_id', $companyId);
            }
        })->when($except, fn ($q) => $q->whereNotIn('id', $except))->selectRaw((Schema::hasColumn('units', 'status') ? "SUM(CASE WHEN status = 'vacant' THEN 1 ELSE 0 END)" : '0').' as vacant, COUNT(*) as total')->first();
        $vacant = (int) ($rows->vacant ?? 0);

        return ['in_use' => (int) ($rows->total ?? 0) - $vacant, 'vacant' => $vacant];
    }

    /**
     * One month's fee.
     *
     * @return array{price: float, in_use: int, vacant: int, discount: float, vacant_rate: float, amount: float, lines: array<int, array{month:string, units:int, rate:float, amount:float}>}
     */
    public static function month(int $companyId, float $price, ?Carbon $at = null, bool $allLet = false): array
    {
        // Hotel and short-stay rooms with bookings in scharge are billed by occupancy (HotelPricing), the rest per unit.
        $hotel = HotelPricing::forCompany($companyId, $at, $allLet);
        ['in_use' => $inUse, 'vacant' => $vacant] = self::unitCounts($companyId, $hotel['unit_ids'] ?? []);
        if ($allLet) {   // the most they would pay: every house let, none at the vacant rate
            [$inUse, $vacant] = [$inUse + $vacant, 0];
        }
        $discount = self::vacantDiscount(self::clientSince($companyId), $at);
        $package = Packages::forCompany($companyId);
        $price = round($price, 2);
        $vacantRate = round($price * (100 - $discount) / 100, 2);
        $lines = [];
        if ($inUse) {
            $lines[] = ['month' => 'Units in use', 'units' => $inUse, 'rate' => $price, 'amount' => round($inUse * $price, 2)];
        }
        if ($vacant) {
            $lines[] = ['month' => 'Vacant units'.($discount > 0 ? ' ('.rtrim(rtrim(number_format($discount, 1), '0'), '.').'% off)' : ''),
                'units' => $vacant, 'rate' => $vacantRate, 'amount' => round($vacant * $vacantRate, 2)];
        }
        if ($hotel) {
            $perRoom = $price + (float) $package['bundle_per_unit'] + (float) $package['addon_per_unit'];
            $lines[] = ['month' => 'Rooms by occupancy: '.$hotel['nights'].' room-nights = '.$hotel['days'].' billable days ('.HotelPricing::nightsPerDay().' nights = 1 day; a room booked all month pays the full rate, an empty room nothing)',
                'units' => $hotel['rooms'], 'rate' => round($perRoom, 2), 'amount' => round($hotel['equiv'] * $perRoom, 2)];
        }
        // Volume rates on the area price: units counted in use first, then vacant (config packages.price_list.volume).
        $off = self::volumeOff($inUse, $vacant, $price, $vacantRate);
        if ($off > 0) {
            $lines[] = ['month' => 'Volume rate (15% off units 101-500, 25% off 501-1,000, 40% off above 1,000)', 'units' => 0, 'rate' => 0, 'amount' => -$off];
        }

        // How the client pays (Packages): the bundle or Kila Kitu per unit, and single modules (minimum per business).
        if ($package['chosen']) {
            $fee = Packages::fee($package['mode'], $package['key'], $package['addons'], $inUse, $vacant, $discount);
            $name = $package['mode'] === 'all_in' ? config('packages.all_in.label', 'Kila Kitu').': everything' : Packages::all()[$package['key']]['label'];
            if ($fee['bundle'] > 0) {
                $per = $package['bundle_per_unit'];
                $lines[] = ['month' => $name.' (KES '.number_format($per).' per unit'.($vacant ? ', vacant at the vacant rate' : '').')', 'units' => 0, 'rate' => 0, 'amount' => $fee['bundle']];
            }
            $others = array_values(array_diff($package['addons'], ['assistant']));
            if ($fee['addons'] > 0) {
                $lines[] = ['month' => 'Single modules: '.implode(', ', array_map(fn ($m) => Modules::label($m), $others))
                    .' (KES '.number_format(Packages::addonPerUnit((string) $package['key'], $others)).' per unit'.($fee['addons_minimum'] ? ', minimum KES '.number_format(Packages::addonMinimum()).' a month' : '').')', 'units' => 0, 'rate' => 0, 'amount' => $fee['addons']];
            }
            if ($fee['ai'] > 0) {
                $lines[] = ['month' => 'AI assistant (KES '.number_format((float) (Packages::addons()['assistant'] ?? 10)).' per unit'.($fee['ai_minimum'] ? ', minimum KES '.number_format(Packages::aiMinimum()).' a month' : '').')', 'units' => 0, 'rate' => 0, 'amount' => $fee['ai']];
            }
        }

        // Free for small accounts; a minimum per account above that (config packages.price_list).
        $sub = round(array_sum(array_column($lines, 'amount')), 2);
        $free = (int) config('packages.price_list.free_units', 0);
        $minimum = (float) config('packages.price_list.minimum', 0);
        $count = $inUse + $vacant + ($hotel['rooms'] ?? 0);
        if ($free > 0 && $count > 0 && $count <= $free && $sub > 0) {
            $lines[] = ['month' => 'Free for up to '.$free.' units', 'units' => 0, 'rate' => 0, 'amount' => -$sub];
        } elseif ($minimum > 0 && $count > $free && $sub > 0 && $sub < $minimum) {
            $lines[] = ['month' => 'Minimum KES '.number_format($minimum).' a month per account', 'units' => 0, 'rate' => 0, 'amount' => round($minimum - $sub, 2)];
        }

        return ['price' => $price, 'in_use' => $inUse, 'vacant' => $vacant, 'discount' => $discount, 'vacant_rate' => $vacantRate,
            'amount' => round(array_sum(array_column($lines, 'amount')), 2), 'lines' => $lines, 'package' => $package];
    }

    /** How much the volume rates take off the area-price lines. */
    public static function volumeOff(int $inUse, int $vacant, float $price, float $vacantRate): float
    {
        $bands = (array) config('packages.price_list.volume', []);
        if (! $bands || $inUse + $vacant <= (int) ($bands[0][0] ?? PHP_INT_MAX)) {
            return 0.0;
        }
        $off = 0.0;
        for ($u = 1; $u <= $inUse + $vacant; $u++) {
            $share = 1.0;
            foreach ($bands as [$upTo, $f]) {
                if ($upTo === null || $u <= $upTo) {
                    $share = (float) $f;
                    break;
                }
            }
            $off += ($u <= $inUse ? $price : $vacantRate) * (1 - $share);
        }

        return round($off, 2);
    }
}
