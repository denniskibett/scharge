<?php

namespace App\Modules\CRM\Support;

use App\Modules\CRM\Models\CrmFollowUp;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Win-rate windows for cold email (CRM › Campaigns): when prospects really respond, which send times win, and which
 * property types win. All times Nairobi. Every count is a person:
 *   - Apple Mail Privacy Protection fetches (crm_email_events.via = 'apple') are left out: neither time nor place is theirs.
 *   - Mail scanners are left out: an open or click within SCANNER_SECONDS of sending is a security scanner fetching
 *     the image or following the demo link as the email arrives, not the prospect.
 *
 * Inputs (all existing data, nothing new is stored):
 *   sent       "email" follow-ups with a tracking token (campaign and Playbook cold emails, resends); sent at done_at
 *   bounced    details.delivery = 'bounced' (crm:mail-delivery, LateBounce); every other email counts as delivered
 *   open/click crm_email_events (EmailEngagement); a click is opening the private demo form from the email
 *   demo       a "demo" follow-up (the demo form submitted) on the company
 *   reply      an inbound "email" follow-up (details.direction = 'in', not an automatic reply), logged by crm:mail-replies
 *   segment    the property type the email went out under (details.type), else PropertyClass::of(company)
 *
 *  - responses: weekday x hour of real opens, clicks, demo bookings and replies.
 *  - sendWindows: weekday x hour we SENT in, with the share of delivered emails that won (a real click, a demo booking
 *    or a reply from that company within WIN_DAYS of sending): the "send then" answer.
 *  - segments: per property type, sent, bounce rate, win rate and its best response window.
 */
class WinRateWindows
{
    public const TZ = 'Africa/Nairobi';

    public const KINDS = ['all' => 'All responses', 'open' => 'Opens', 'click' => 'Demo form visits', 'demo' => 'Demo bookings', 'reply' => 'Replies'];

    public const PERIODS = [30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'];

    /** Hours shown as columns (7am to 8pm); anything else is "Night". */
    public const HOURS = [7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20];

    public const WIN_DAYS = 7;

    /** An open or click this soon after sending is a mail scanner, not a person. */
    public const SCANNER_SECONDS = 120;

    /** A send slot needs this many delivered emails behind it to be named the best time to send. */
    public const MIN_SENT = 10;

    public const NO_SEGMENT = 'none';

    /** Segment filter options: property types, plus emails whose company has none yet. */
    public static function segments(): array
    {
        return array_combine(PropertyClass::CLASSES, PropertyClass::CLASSES) + [self::NO_SEGMENT => 'No property type'];
    }

    /**
     * @return array{responses: array, sendWindows: array, segments: Collection, totals: array}
     */
    public static function build(?Authenticatable $user, ?string $segment = null, int $days = 90, string $kind = 'all'): array
    {
        $since = now()->subDays($days);

        // Tracked cold emails sent in the period (the ones this user may see), the base for everything else.
        $emails = CrmAccess::followUps(CrmFollowUp::where('type', 'email')->whereNotNull('details->track'), $user)
            ->whereNotNull('company_id')->where('created_at', '>=', $since)
            ->with('company:id,crm_profile,kind')
            ->get(['id', 'company_id', 'details', 'done_at', 'created_at'])
            ->map(fn (CrmFollowUp $e) => (object) [
                'id' => $e->id,
                'company' => $e->company_id,
                'sent' => ($e->done_at ?? $e->created_at)->copy(),
                'bounced' => $e->detail('delivery') === 'bounced',
                'segment' => $e->detail('type') ?: ($e->company ? PropertyClass::of($e->company) : null) ?: self::NO_SEGMENT,
            ])
            ->when($segment, fn (Collection $c) => $c->where('segment', $segment)->values());
        $sentAt = $emails->pluck('sent', 'id');
        $companyOf = $emails->pluck('company', 'id');
        $companies = $emails->pluck('company')->unique()->values();

        // Real responses: ['kind', 'at', 'company'].
        $events = collect();
        if (EmailEngagement::installed() && $emails->isNotEmpty()) {
            foreach ($emails->pluck('id')->chunk(1000) as $ids) {
                DB::table('crm_email_events')->whereIn('follow_up_id', $ids->all())->where('via', '!=', 'apple')
                    ->get(['follow_up_id', 'kind', 'occurred_at'])
                    ->each(function ($e) use ($sentAt, $companyOf, $events) {
                        $sent = $sentAt[$e->follow_up_id];
                        $at = Carbon::parse($e->occurred_at);
                        if ($at->lt($sent->copy()->addSeconds(self::SCANNER_SECONDS))) {
                            return;   // a mail scanner opening the image or the demo link as the email arrived
                        }
                        $events->push(['kind' => $e->kind === 'click' ? 'click' : 'open', 'at' => $at, 'company' => $companyOf[$e->follow_up_id]]);
                    });
            }
        }
        foreach ($companies->chunk(1000) as $ids) {
            CrmFollowUp::whereIn('company_id', $ids->all())->where('created_at', '>=', $since)
                ->where(fn ($q) => $q->where('type', 'demo')
                    ->orWhere(fn ($r) => $r->where('type', 'email')->where('details->direction', 'in')->whereNull('details->auto')))
                ->get(['company_id', 'type', 'done_at', 'created_at'])
                ->each(fn ($f) => $events->push([
                    'kind' => $f->type === 'demo' ? 'demo' : 'reply',
                    'at' => $f->type === 'demo' ? $f->created_at : ($f->done_at ?? $f->created_at),
                    'company' => $f->company_id,
                ]));
        }

        $shown = $kind === 'all' ? $events : $events->where('kind', $kind);
        $responses = self::grid($shown->map(fn ($e) => [$e['at'], 1]));

        // A delivered email wins with a real click, demo booking or reply from its company within WIN_DAYS.
        $wins = $events->whereIn('kind', ['click', 'demo', 'reply'])->groupBy('company');
        $won = fn ($m) => ($wins[$m->company] ?? collect())->contains(fn ($e) => $e['at']->gte($m->sent) && $e['at']->lte($m->sent->copy()->addDays(self::WIN_DAYS)));
        $delivered = $emails->where('bounced', false);
        $sendWindows = self::grid($delivered->map(fn ($m) => [$m->sent, $won($m) ? 1 : 0]), rates: true);

        // A company's responses count for the property type of its latest email.
        $segmentOf = $emails->sortBy('id')->pluck('segment', 'company');
        $names = self::segments();
        $segments = $emails->groupBy('segment')->map(function (Collection $ms, string $key) use ($events, $won, $names, $segmentOf) {
            $delivered = $ms->where('bounced', false);
            $theirs = $events->filter(fn ($e) => ($segmentOf[$e['company']] ?? null) === $key);
            $wonCount = $delivered->filter($won)->count();

            return [
                'key' => $key,
                'name' => $names[$key] ?? $key,
                'sent' => $ms->count(),
                'bounce_rate' => round($ms->where('bounced', true)->count() / $ms->count() * 100),
                'won' => $wonCount,
                'win_rate' => $delivered->count() ? round($wonCount / $delivered->count() * 100, 1) : 0.0,
                'replies' => $theirs->where('kind', 'reply')->count(),
                'demos' => $theirs->where('kind', 'demo')->count(),
                'best' => self::grid($theirs->map(fn ($e) => [$e['at'], 1]))['best'],
            ];
        })->sortByDesc(fn ($s) => [$s['win_rate'], $s['sent']])->values();

        return [
            'responses' => $responses,
            'sendWindows' => $sendWindows,
            'segments' => $segments,
            'totals' => [
                'sent' => $emails->count(),
                'delivered' => $delivered->count(),
                'won' => $delivered->filter($won)->count(),
                'events' => $events->countBy('kind')->all(),
            ],
        ];
    }

    /**
     * Weekday (1 Monday..7 Sunday) x column (an hour of HOURS, or 'night') from [time, value] pairs.
     * Counts, or with $rates the share of value 1 per cell (with n). 'best' is the busiest / best-rate cell.
     *
     * @return array{cells: array, max: float, best: ?array}
     */
    public static function grid(Collection $points, bool $rates = false): array
    {
        $cells = [];
        foreach ($points as [$at, $value]) {
            $local = Carbon::parse($at)->tz(self::TZ);
            $hour = (int) $local->format('G');
            $col = in_array($hour, self::HOURS, true) ? $hour : 'night';
            $cells[$local->dayOfWeekIso][$col] ??= ['n' => 0, 'hits' => 0];
            $cells[$local->dayOfWeekIso][$col]['n']++;
            $cells[$local->dayOfWeekIso][$col]['hits'] += $value;
        }
        $best = null;
        $max = 0.0;
        foreach ($cells as $day => $cols) {
            foreach ($cols as $col => $c) {
                $value = $rates ? $c['hits'] / $c['n'] * 100 : $c['hits'];
                $cells[$day][$col]['value'] = $rates ? round($value, 1) : (int) $value;
                $max = max($max, (float) $value);
                if ((! $rates || $c['n'] >= self::MIN_SENT) && $value > 0 && (! $best || $value > $best['value'])) {
                    $best = ['day' => $day, 'col' => $col, 'value' => $rates ? round($value, 1) : (int) $value, 'n' => $c['n']];
                }
            }
        }

        return ['cells' => $cells, 'max' => $max, 'best' => $best];
    }

    /** "Fri 8–9am", "Tue night". */
    public static function label(?array $cell): ?string
    {
        if (! $cell) {
            return null;
        }
        $day = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$cell['day']];
        if ($cell['col'] === 'night') {
            return $day.' night';
        }
        $fmt = fn (int $h) => ($h % 12 ?: 12).($h < 12 ? 'am' : 'pm');

        return $day.' '.$fmt((int) $cell['col']).'–'.$fmt((int) $cell['col'] + 1);
    }

    /** Shade 0..4 for a cell value against the grid's max (the classes are mapped in the view). */
    public static function level(float $value, float $max): int
    {
        return $value <= 0 || $max <= 0 ? 0 : max(1, (int) ceil($value / $max * 4));
    }
}
