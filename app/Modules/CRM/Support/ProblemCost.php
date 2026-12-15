<?php

namespace App\Modules\CRM\Support;

/**
 * Problem-first pitch (owner, 15 Dec 2026): the demo form shows the prospect their problems, not our features; they put
 * a rough number on what each one costs them a month, and only then do we show what scharge would save.
 *
 * Each problem is asked in the prospect's own terms: hours a month (turned into shillings with what a month of that
 * person's time costs) or shillings a month. The saving per problem is a conservative share ("share") of that cost,
 * shown with the reason, and scharge's own fee is taken off, so the figure is a net saving and never oversold.
 */
class ProblemCost
{
    /** Working hours in a month, to turn a monthly salary into an hourly cost. */
    public const HOURS_A_MONTH = 176;

    public const DEFAULT_STAFF_COST = 30000;

    /**
     * group => key => [problem (their words), unit 'hours'|'kes', share scharge removes, why (shown with the saving)].
     */
    public const PROBLEMS = [
        'rent' => [
            'chasing' => ['Chasing tenants for rent and confirming M-Pesa messages by hand', 'hours', 0.7, 'bills go out by SMS and every payment matches itself to the tenant'],
            'month_end' => ['Month end: invoices, receipts and landlord statements', 'hours', 0.8, 'invoices, receipts and statements are produced for you'],
            'utilities' => ['Water and service charge worked out by hand', 'hours', 0.7, 'meter readings become bills on the same invoice'],
            'arrears' => ['Rent that comes in late or not at all', 'kes', 0.25, 'automatic reminders and a live arrears list'],
            'vacancy' => ['Rent lost to units standing empty', 'kes', 0.2, 'vacant units are listed with photos straight away'],
            'tools' => ['What you pay today for property software and bulk SMS', 'kes', 1.0, 'one system, with SMS included'],
        ],
        'shortstay' => [
            'commission' => ['Platform commission paid to Airbnb, Booking.com and others', 'kes', 0.3, 'repeat and local guests book on your own page with no commission'],
            'calendar' => ['Calendars, double bookings and guest messages across platforms', 'hours', 0.6, 'one calendar for every unit and platform'],
            'utilities' => ['Power and water per unit you cannot track', 'kes', 0.15, 'per-unit utility tracking shows what each stay really earned'],
            'owners' => ['Owner statements and payouts for units you co-host', 'hours', 0.8, 'owner statements and payouts are produced for you'],
            'tools' => ['What you pay today for booking or channel software', 'kes', 1.0, 'one system for bookings and payments'],
        ],
        'developer' => [
            'handover' => ['Service charge not collected after hand-over', 'kes', 0.3, 'residents are billed from day one and reminded automatically'],
            'reconcile' => ['Reconciling buyer and resident payments by hand', 'hours', 0.7, 'every M-Pesa and bank payment matches itself to the unit'],
            'utilities' => ['Water and power bills and disputes in your estates', 'hours', 0.6, 'metered billing per unit, with readings residents can see'],
            'tools' => ['What you pay today for estate software and bulk SMS', 'kes', 1.0, 'one system, with SMS included'],
        ],
    ];

    /** Which problem list fits them: from the role they picked, else their property mix. */
    public static function group(?string $role, array $mix = []): string
    {
        return match (true) {
            $role === 'bnb_host' => 'shortstay',
            $role === 'developer' => 'developer',
            ! empty($mix) && array_key_first($mix) === 'Short-stay' => 'shortstay',
            default => 'rent',
        };
    }

    public static function problems(string $group): array
    {
        return self::PROBLEMS[$group] ?? self::PROBLEMS['rent'];
    }

    /**
     * What their problems cost a month, what scharge would cost, and the net saving.
     *
     * @param  array<string, int|float|string|null>  $answers  problem key => hours or KES a month
     * @return array{group: string, staff_cost: int, lines: array, cost: int, saving_gross: int, fee: int, fee_label: string, saving: int, units: int}
     */
    public static function estimate(string $group, array $answers, ?int $staffCost, int $units, int $avgRent = 0, int $vacant = 0): array
    {
        $staffCost = $staffCost && $staffCost > 0 ? $staffCost : self::DEFAULT_STAFF_COST;
        $hourly = $staffCost / self::HOURS_A_MONTH;
        $lines = [];
        foreach (self::problems($group) as $key => [$problem, $unit, $share, $why]) {
            $value = max(0, (float) ($answers[$key] ?? 0));
            if ($value <= 0) {
                continue;
            }
            $cost = $unit === 'hours' ? $value * $hourly : $value;
            $lines[] = [
                'key' => $key, 'problem' => $problem, 'unit' => $unit, 'value' => $value + 0,
                'cost' => (int) round($cost), 'share' => $share, 'saving' => (int) round($cost * $share), 'why' => $why,
            ];
        }
        [$fee, $feeLabel] = self::fee($group, $units, $avgRent, $vacant);
        $gross = array_sum(array_column($lines, 'saving'));

        return [
            'group' => $group, 'staff_cost' => $staffCost, 'lines' => $lines,
            'cost' => array_sum(array_column($lines, 'cost')), 'saving_gross' => $gross,
            'fee' => $fee, 'fee_label' => $feeLabel, 'saving' => $gross - $fee, 'units' => $units,
        ];
    }

    /**
     * scharge's monthly fee for them, without the transaction charge (it is never itemised for clients).
     * With an average rent: rent collection (the processing % of rent from let units; vacant units cost nothing).
     * Otherwise per unit at the mid area rate for their property type, before volume rates.
     *
     * @return array{0: int, 1: string}
     */
    public static function fee(string $group, int $units, int $avgRent = 0, int $vacant = 0): array
    {
        if ($units <= 0) {
            return [0, 'scharge'];
        }
        $pct = (float) config('settlement.processing.percent', 0.75);
        if ($group !== 'shortstay' && $avgRent > 0) {
            $let = max(0, $units - min($vacant, $units));

            return [(int) round($let * $avgRent * $pct / 100), 'scharge rent collection ('.rtrim(rtrim(number_format($pct, 2), '0'), '.').'% of rent collected, plus a small transaction charge per settlement)'];
        }
        $types = (array) config('packages.price_list.types');
        $type = $group === 'shortstay' ? ($types[1] ?? null) : ($types[0] ?? null);
        $rates = (array) ($type['rates'] ?? [60]);
        $rate = (int) ($rates[intdiv(count($rates), 2)] ?? 60);

        return [$units * $rate, 'scharge per '.($type['unit'] ?? 'unit').' (KES '.number_format($rate).' a month for a mid-priced area, plus a small transaction charge per settlement)'];
    }
}
