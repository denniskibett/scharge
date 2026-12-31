<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Greetings staff have put on a date and time (greeting_schedules). emails:greeting-due sends them, every minute.
 * Nothing is scheduled by itself: a person picks the time for each greeting, each year.
 */
final class GreetingSchedule
{
    /** Later than this (the server was down, say), it is stopped and not sent: a late greeting is worse than none. */
    private const LATEST_HOURS = 12;

    public static function all(): \Illuminate\Support\Collection
    {
        return DB::table('greeting_schedules')->get()->keyBy('greeting');
    }

    public static function find(string $greeting): ?object
    {
        return DB::table('greeting_schedules')->where('greeting', $greeting)->first();
    }

    /** False when it is already going out or gone. */
    public static function set(object $o, CarbonImmutable $at, int $people, array $fills, ?int $userId): bool
    {
        $greeting = Occasion::greeting($o);
        $row = ['occasion' => $o->key, 'send_at' => $at->utc()->setTimezone(config('app.timezone')), 'status' => 'scheduled', 'people' => $people,
            'fills' => $fills ? json_encode($fills) : null, 'result' => null, 'user_id' => $userId, 'updated_at' => now()];
        if (DB::table('greeting_schedules')->insertOrIgnore($row + ['greeting' => $greeting, 'created_at' => now()]) === 1) {
            return true;
        }

        return DB::table('greeting_schedules')->where('greeting', $greeting)->whereIn('status', ['scheduled', 'cancelled', 'stopped'])->update($row) > 0;
    }

    public static function cancel(string $greeting): bool
    {
        return DB::table('greeting_schedules')->where('greeting', $greeting)->where('status', 'scheduled')->update(['status' => 'cancelled', 'updated_at' => now()]) > 0;
    }

    /** Sends what is due. A run that was cut off carries on: nobody is emailed twice (Greeting::claim). */
    public static function run(): array
    {
        $done = [];
        foreach (DB::table('greeting_schedules')->whereIn('status', ['scheduled', 'sending'])->where('send_at', '<=', now())->orderBy('send_at')->get() as $s) {
            $from = $s->status;
            if ($from === 'scheduled' && DB::table('greeting_schedules')->where('id', $s->id)->where('status', 'scheduled')->update(['status' => 'sending', 'updated_at' => now()]) === 0) {
                continue; // cancelled a moment ago
            }
            [$status, $result] = self::send($s, $from === 'sending');
            DB::table('greeting_schedules')->where('id', $s->id)->update(['status' => $status, 'result' => mb_substr($result, 0, 255), 'updated_at' => now()]);
            $done[] = $s->greeting.': '.$result;
        }

        return $done;
    }

    /** @return array{0: string, 1: string} status, what happened */
    private static function send(object $s, bool $resumed): array
    {
        if (! $resumed && now()->diffInHours($s->send_at, true) > self::LATEST_HOURS) {
            return ['stopped', 'Not sent: the server was not running at the chosen time.'];
        }
        $now = Greeting::audience($s->greeting)->count();
        // Far more people than staff were shown: something is wrong with the list (25 Dec 2026: 407 made-up addresses bounced)
        if ($now > $s->people * 1.25 + 20) {
            return ['stopped', "Not sent: it would reach {$now} people, but {$s->people} were expected. Check, then schedule it again."];
        }
        $set = collect(json_decode($s->fills ?? '[]', true))->map(fn ($v, $k) => "$k=$v")->values()->all();
        $code = Artisan::call('emails:greeting', ['occasion' => $s->occasion, '--for' => $s->greeting, '--send' => true, '--any-day' => true, '--limit' => 5000,
            '--per-minute' => app()->runningUnitTests() ? 0 : 20, '--set' => $set]);
        $sent = DB::table('greeting_sends')->where('greeting', $s->greeting)->count();
        if ($code !== 0 && $sent === 0) {
            return ['stopped', 'Not sent: '.(trim(Artisan::output()) ?: 'see the log.')];
        }
        $left = Greeting::audience($s->greeting)->count();

        return ['sent', $sent.' sent'.($left ? ", {$left} not sent (address not usable, or it failed)" : '').'.'];
    }
}
