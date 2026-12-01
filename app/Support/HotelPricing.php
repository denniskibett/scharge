<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hotels and short stays pay by occupancy (owner, 1 Dec 2026): every 2 nights a room is booked count as 1 billable day,
 * and a day costs the room's monthly rate ÷ 15, so a room booked every night of the month pays the full room rate and
 * an empty room pays nothing (config packages.hotel). Nights come from the bookings kept in scharge (bookings table);
 * a business that keeps no bookings in scharge stays on the flat per-room fee.
 */
class HotelPricing
{
    public const STAY_TYPES = ['short_stay', 'bnb', 'mixed', 'hotel'];

    public static function nightsPerDay(): int
    {
        return max(1, (int) config('packages.hotel.nights_per_day', 2));
    }

    public static function daysPerMonth(): int
    {
        return max(1, (int) config('packages.hotel.days_per_month', 15));
    }

    /**
     * Rooms billed by occupancy this month, or null when the business is on the flat fee.
     *
     * @return array{unit_ids: int[], rooms: int, nights: int, days: int, equiv: float}|null
     */
    public static function forCompany(int $companyId, ?Carbon $at = null, bool $full = false): ?array
    {
        if (! config('packages.hotel.occupancy', true) || ! Schema::hasTable('bookings') || ! Schema::hasColumn('units', 'stay_type')) {
            return null;
        }
        $units = DB::table('units')->whereIn('stay_type', self::STAY_TYPES)->where(function ($q) use ($companyId) {
            $q->whereIn('property_id', DB::table('properties')->where('company_id', $companyId)->select('id'));
            if (Schema::hasColumn('units', 'company_id')) {
                $q->orWhere('company_id', $companyId);
            }
        })->pluck('id')->map(fn ($i) => (int) $i)->all();
        if (! $units) {
            return null;
        }
        // Only businesses that keep their bookings in scharge (any booking in the last 90 days).
        if (! DB::table('bookings')->whereIn('unit_id', $units)->where('check_out', '>=', now()->subDays(90)->toDateString())->exists()) {
            return null;
        }
        $from = ($at ?? now('Africa/Nairobi'))->copy()->tz('Africa/Nairobi')->startOfMonth();
        $to = $from->copy()->addMonth();
        $equiv = 0.0;
        $nightsAll = 0;
        $daysAll = 0;
        foreach ($units as $unit) {
            $nights = $full ? $from->daysInMonth : self::nights($unit, $from, $to);
            $days = intdiv($nights, self::nightsPerDay());
            $equiv += min(1.0, $days / self::daysPerMonth());
            $nightsAll += $nights;
            $daysAll += $days;
        }

        return ['unit_ids' => $units, 'rooms' => count($units), 'nights' => $nightsAll, 'days' => $daysAll, 'equiv' => round($equiv, 6)];
    }

    /** Nights a room is booked between $from and $to (bookings not cancelled; overlapping stays counted once). */
    public static function nights(int $unitId, Carbon $from, Carbon $to): int
    {
        $taken = [];
        $rows = DB::table('bookings')->where('unit_id', $unitId)->whereNotIn('status', ['cancelled', 'canceled', 'declined', 'blocked'])
            ->where('check_in', '<', $to->toDateString())->where('check_out', '>', $from->toDateString())->get(['check_in', 'check_out']);
        foreach ($rows as $b) {
            $d = Carbon::parse($b->check_in)->max($from);
            $end = Carbon::parse($b->check_out)->min($to);
            for (; $d->lt($end); $d->addDay()) {
                $taken[$d->toDateString()] = true;
            }
        }

        return count($taken);
    }
}
