<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The greetings calendar (greeting_occasions): when each day falls, and its wording with the {{blanks}} filled in. */
final class Occasion
{
    public const TIMEZONE = 'Africa/Nairobi';

    public const KINDS = ['public' => 'Public holiday', 'observance' => 'Special day', 'business' => 'Company day'];

    public static function find(string $key): ?object
    {
        return DB::table('greeting_occasions')->where('key', $key)->first();
    }

    /** Every occasion with its next date (->next, null when it has none yet), soonest first. */
    public static function upcoming(): Collection
    {
        return DB::table('greeting_occasions')->orderBy('id')->get()
            ->each(fn ($o) => $o->next = self::next($o))
            ->sortBy(fn ($o) => $o->next?->toDateString() ?? '9999')->values();
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    public static function next(object $o): ?CarbonImmutable
    {
        $today = self::today();
        foreach ([$today->year, $today->year + 1] as $year) {
            $date = self::dateIn($o, $year);
            if ($date && $date->gte($today)) {
                return $date;
            }
        }

        return null;
    }

    /** The date nearest to today, so a New Year greeting sent on 31 December counts for the year that is starting. */
    public static function nearest(object $o): ?CarbonImmutable
    {
        $today = self::today();

        return collect([-1, 0, 1])->map(fn ($n) => self::dateIn($o, $today->year + $n))->filter()
            ->sortBy(fn ($d) => abs($d->timestamp - $today->timestamp))->first();
    }

    /** What its sends are recorded as this time round: madaraka-2027. */
    public static function greeting(object $o): string
    {
        return $o->key.'-'.(self::nearest($o) ?? self::today())->year;
    }

    /** The day it falls on in that year. Null for personal days, and for a typed-in date (Idd, Diwali, closing day) not set for that year. */
    public static function dateIn(object $o, int $year): ?CarbonImmutable
    {
        [$type, $value] = explode(':', $o->rule, 2) + [1 => ''];
        $day = fn (string $d) => CarbonImmutable::parse($d, self::TIMEZONE)->startOfDay();
        if ($type === 'fixed') {
            return $day("{$year}-{$value}");
        }
        if ($type === 'easter') {
            return $day(self::easter($year))->addDays((int) $value);
        }
        if ($type === 'nth') {
            [$month, $weekday, $nth] = array_map('intval', explode('-', $value));
            $first = $day(sprintf('%d-%02d-01', $year, $month));

            return $first->addDays(($weekday - $first->dayOfWeekIso + 7) % 7 + 7 * ($nth - 1));
        }

        return $type === 'set' && $o->date_on && (int) substr($o->date_on, 0, 4) === $year ? $day(substr($o->date_on, 0, 10)) : null;
    }

    /** Easter Sunday (Gregorian). */
    private static function easter(int $y): string
    {
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $n = $h + $l - 7 * intdiv($a + 11 * $h + 22 * $l, 451) + 114;

        return sprintf('%d-%02d-%02d', $y, intdiv($n, 31), $n % 31 + 1);
    }

    /** The wording with its blanks filled. A blank with no value stays as {{it}}, so the sender can refuse (blanks()). */
    public static function words(object $o, array $values): array
    {
        $fill = fn (string $t) => preg_replace_callback('/\{\{\s*(\w+)\s*\}\}/', fn ($m) => (string) ($values[$m[1]] ?? $m[0]), $t);

        return ['subject' => $fill($o->subject), 'heading' => $fill($o->heading), 'body1' => $fill($o->body_1), 'body2' => $fill($o->body_2)];
    }

    /** Blanks this wording needs that $values does not give, e.g. opening_date. */
    public static function blanks(object $o, array $values): array
    {
        preg_match_all('/\{\{\s*(\w+)\s*\}\}/', $o->subject.$o->heading.$o->body_1.$o->body_2, $m);

        return array_values(array_diff(array_unique($m[1]), array_keys(array_filter($values, fn ($v) => $v !== null && $v !== ''))));
    }
}
