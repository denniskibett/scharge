<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The top of every dashboard (partials.dashboard.hero), one shape for every role:
 *   title + context, a headline card (number, 14-day trend, three-way split), a ring, a small stat with a bar,
 *   a 7-day bar chart and two tabs of recent activity.
 * Each role gets its own numbers: sysadmin (money through scharge, deals), owners / managers / accountants (their
 * collections, occupancy, arrears), tenants (what they owe), meter readers (the route), maintenance (repairs),
 * security (visitors). Cached 5 minutes per person.
 */
class DashboardHero
{
    public static function for($user): array
    {
        return Cache::remember('dashboard_hero_'.$user->id, 300, function () use ($user) {
            try {
                return match (true) {
                    $user->hasRole('sysadmin') => self::sysadmin($user),
                    $user->hasRole('tenant') && ! $user->hasAnyRole(['admin', 'property_manager', 'accountant']) => self::tenant($user),
                    $user->hasRole('meter_reader') => self::meterReader($user),
                    $user->hasRole('maintenance') => self::maintenance($user),
                    $user->hasRole('security') => self::security($user),
                    $user->hasAnyRole(['cleaning_staff', 'guest']) && ! $user->hasAnyRole(['admin', 'property_manager', 'accountant']) => self::blank($user),
                    default => self::company($user),
                };
            } catch (\Throwable $e) {
                report($e);

                return self::blank($user);
            }
        });
    }

    // ---- helpers --------------------------------------------------------------------------------------------------

    private static function nbo(): Carbon
    {
        return now('Africa/Nairobi');
    }

    /** Daily totals for the last $days days (Nairobi), oldest first. */
    private static function daily($query, string $dateCol, ?string $sumCol, int $days = 14): array
    {
        $from = self::nbo()->subDays($days - 1)->startOfDay();
        $rows = (clone $query)->where($dateCol, '>=', $from->copy()->utc())->get([$dateCol.' as d'] + ($sumCol ? [1 => $sumCol.' as v'] : []));
        $out = array_fill(0, $days, 0.0);
        foreach ($rows as $r) {
            $i = (int) $from->diffInDays(Carbon::parse($r->d)->tz('Africa/Nairobi')->startOfDay());
            if ($i >= 0 && $i < $days) {
                $out[$i] += $sumCol ? (float) $r->v : 1;
            }
        }

        return $out;
    }

    /** The last 7 days as bars: labels M T W..., values, today highlighted. */
    private static function week(array $daily14): array
    {
        $vals = array_slice($daily14, -7);
        $labels = [];
        for ($i = 6; $i >= 0; $i--) {
            $labels[] = substr(self::nbo()->subDays($i)->format('D'), 0, 1);
        }

        return ['labels' => $labels, 'values' => $vals, 'highlight' => 6];
    }

    private static function pct(float $part, float $whole): int
    {
        return $whole > 0 ? (int) round($part / $whole * 100) : 0;
    }

    private static function kes(float $v): string
    {
        return $v >= 1000000 ? 'KES '.rtrim(rtrim(number_format($v / 1000000, 1), '0'), '.').'M' : ($v >= 10000 ? 'KES '.rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'k' : 'KES '.number_format($v));
    }

    private static function delta(array $daily14): ?int
    {
        $last = array_sum(array_slice($daily14, -7));
        $before = array_sum(array_slice($daily14, 0, 7));

        return $before > 0 ? (int) round(($last - $before) / $before * 100) : null;
    }

    private static function blank($user): array
    {
        return ['title' => 'Dashboard', 'context' => $user->company?->name ?? 'scharge', 'action' => null, 'kpi' => null, 'ring' => null, 'mini' => null, 'bars' => null, 'tabs' => []];
    }

    /** Payments of a company (through its bills), not deleted. */
    private static function payments(?int $companyId)
    {
        return DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->whereNull('payments.deleted_at')
            ->when($companyId, fn ($q) => $q->where('invoices.company_id', $companyId));
    }

    /** Share of collections by charge this month, as three splits (rent / water / other). */
    private static function chargeSplit(?int $companyId): array
    {
        $items = DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->when($companyId, fn ($q) => $q->where('invoices.company_id', $companyId))
            ->where('invoice_items.paid_amount', '>', 0)->where('invoice_items.updated_at', '>=', self::nbo()->subDays(90)->utc())
            ->selectRaw('invoice_items.item_type t, sum(invoice_items.paid_amount) a')->groupBy('invoice_items.item_type')->pluck('a', 't');
        $total = (float) $items->sum();
        $rent = (float) ($items['rent'] ?? 0);
        $water = (float) ($items['water'] ?? 0);

        return [['label' => 'Rent', 'value' => self::pct($rent, $total).'%'], ['label' => 'Water', 'value' => self::pct($water, $total).'%'],
            ['label' => 'Other', 'value' => ($total > 0 ? max(0, 100 - self::pct($rent, $total) - self::pct($water, $total)) : 0).'%']];
    }

    private static function unitsOf(?int $companyId)
    {
        return DB::table('units')->when($companyId, fn ($q) => $q->where(fn ($w) => $w->where('units.company_id', $companyId)
            ->orWhereIn('units.property_id', DB::table('properties')->where('company_id', $companyId)->select('id'))));
    }

    // ---- roles ----------------------------------------------------------------------------------------------------

    private static function sysadmin($user): array
    {
        $pay = self::payments(null)->where('payments.created_at', '>=', self::nbo()->startOfMonth()->utc());
        $daily = self::daily(self::payments(null), 'payments.created_at', 'payments.amount');
        $stages = DB::table('companies')->whereIn('crm_stage', ['qualified', 'demo_booked', 'proposal', 'negotiation'])
            ->when(Schema::hasColumn('companies', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->selectRaw('crm_stage s, count(*) n')->groupBy('crm_stage')->pluck('n', 's');
        $replies = (int) DB::table('companies')->where('reply_pending', true)->count();
        $answered = (int) DB::table('crm_follow_ups')->where('type', 'email')->where('status', 'done')->where('title', 'like', 'Answered%')->where('done_at', '>=', self::nbo()->subDays(7)->utc())->count();
        $emails = self::daily(DB::table('crm_follow_ups')->where('type', 'email')->where('status', 'done'), 'done_at', null);
        $won = (int) DB::table('companies')->where('crm_stage', 'won')->where('updated_at', '>=', self::nbo()->startOfMonth()->utc())->count();

        return [
            'title' => 'Business', 'context' => 'scharge · every client', 'action' => ['label' => 'Open the CRM', 'url' => route('crm.index')],
            'kpi' => ['label' => 'Collected this month', 'value' => self::kes((float) (clone $pay)->sum('payments.amount')), 'series' => $daily, 'splits' => self::chargeSplit(null)],
            'ring' => ['label' => 'Open deals', 'value' => (int) $stages->sum(), 'segments' => [
                ['label' => 'Qualified', 'value' => (int) ($stages['qualified'] ?? 0)], ['label' => 'Demo booked', 'value' => (int) ($stages['demo_booked'] ?? 0)],
                ['label' => 'Proposal', 'value' => (int) ($stages['proposal'] ?? 0)], ['label' => 'Negotiation', 'value' => (int) ($stages['negotiation'] ?? 0)]]],
            'mini' => ['label' => 'Replies waiting', 'value' => $replies, 'progress' => self::pct($answered, $answered + $replies), 'note' => $answered.' answered this week', 'url' => route('crm.inbox.index')],
            'bars' => self::week($emails) + ['title' => 'Emails sent', 'footer' => ['label' => 'Won this month', 'sub' => self::nbo()->format('F'), 'value' => $won]],
            'tabs' => [
                ['label' => 'Replies', 'rows' => DB::table('companies')->where('reply_pending', true)->orderByDesc('updated_at')->limit(5)->get(['id', 'name', 'crm_stage'])
                    ->map(fn ($c) => ['title' => $c->name, 'sub' => 'Waiting for our answer', 'tag' => \App\Models\Company::CRM_STAGES[$c->crm_stage] ?? '—', 'value' => null, 'url' => route('crm.companies.show', $c->id)])->all()],
                ['label' => 'Payments', 'rows' => self::payments(null)->leftJoin('companies', 'companies.id', '=', 'invoices.company_id')->orderByDesc('payments.created_at')->limit(5)
                    ->get(['payments.amount', 'payments.payment_method', 'payments.created_at', 'companies.name'])
                    ->map(fn ($p) => ['title' => self::kes((float) $p->amount), 'sub' => Carbon::parse($p->created_at)->tz('Africa/Nairobi')->format('D j M, H:i'), 'tag' => $p->name ?? '—', 'value' => ucfirst((string) $p->payment_method), 'url' => null])->all()],
            ],
        ];
    }

    private static function company($user): array
    {
        $cid = Modules::companyOf($user);
        $cid = $cid ? (int) $cid : null;
        $month = self::nbo()->startOfMonth()->utc();
        $daily = self::daily(self::payments($cid), 'payments.created_at', 'payments.amount');
        $collected = (float) self::payments($cid)->where('payments.created_at', '>=', $month)->sum('payments.amount');
        $units = self::unitsOf($cid);
        $total = (clone $units)->count();
        $let = (clone $units)->where('units.status', 'occupied')->count();
        $billed = (float) DB::table('invoices')->when($cid, fn ($q) => $q->where('company_id', $cid))->where('billing_month', '>=', self::nbo()->startOfMonth()->toDateString())->sum('total_amount');
        $arrears = (float) DB::table('invoices')->when($cid, fn ($q) => $q->where('company_id', $cid))->where('status', '!=', 'paid')->selectRaw('coalesce(sum(total_amount - total_paid), 0) a')->value('a');
        $paidBills = (int) DB::table('invoices')->when($cid, fn ($q) => $q->where('company_id', $cid))->where('status', 'paid')->where('updated_at', '>=', $month)->count();
        $company = $cid ? \App\Models\Company::withoutGlobalScopes()->find($cid) : null;

        return [
            'title' => 'Dashboard', 'context' => $company?->name ?? 'Your properties', 'action' => ['label' => 'New bill', 'url' => route('invoices.index')],
            'kpi' => ['label' => 'Collected this month', 'value' => self::kes($collected), 'series' => $daily, 'splits' => self::chargeSplit($cid), 'delta' => self::delta($daily)],
            'ring' => ['label' => 'Occupancy', 'value' => self::pct($let, $total).'%', 'segments' => [['label' => 'Let', 'value' => $let], ['label' => 'Vacant', 'value' => max(0, $total - $let)]]],
            'mini' => ['label' => 'Tenant arrears', 'value' => self::kes($arrears), 'progress' => self::pct($collected, max($billed, $collected)), 'note' => self::pct($collected, max($billed, $collected)).'% of this month collected', 'url' => route('invoices.index')],
            'bars' => self::week($daily) + ['title' => 'Collections', 'footer' => ['label' => 'Bills paid', 'sub' => self::nbo()->format('F'), 'value' => $paidBills]],
            'tabs' => [
                ['label' => 'Payments', 'rows' => self::payments($cid)->leftJoin('tenants', 'tenants.id', '=', 'payments.tenant_id')->leftJoin('users', 'users.id', '=', 'tenants.user_id')
                    ->orderByDesc('payments.created_at')->limit(5)->get(['payments.amount', 'payments.payment_method', 'payments.created_at', 'users.name'])
                    ->map(fn ($p) => ['title' => $p->name ?? 'Tenant', 'sub' => Carbon::parse($p->created_at)->tz('Africa/Nairobi')->format('D j M, H:i'), 'tag' => ucfirst((string) $p->payment_method), 'value' => self::kes((float) $p->amount), 'url' => null])->all()],
                ['label' => 'Unpaid', 'rows' => DB::table('invoices')->when($cid, fn ($q) => $q->where('invoices.company_id', $cid))->where('invoices.status', '!=', 'paid')
                    ->whereRaw('invoices.total_amount > invoices.total_paid')->orderByDesc('invoices.billing_month')->limit(5)->get(['invoices.id', 'invoices.billing_month', 'invoices.total_amount', 'invoices.total_paid'])
                    ->map(fn ($i) => ['title' => 'Bill #'.$i->id, 'sub' => $i->billing_month ? Carbon::parse($i->billing_month)->format('F Y') : '', 'tag' => 'Unpaid', 'value' => self::kes((float) $i->total_amount - (float) $i->total_paid), 'url' => route('invoices.show', $i->id)])->all()],
            ],
        ];
    }

    private static function tenant($user): array
    {
        $tenantIds = DB::table('tenants')->where('user_id', $user->id)->pluck('id');
        $tenancyIds = DB::table('tenancies')->whereIn('tenant_id', $tenantIds)->pluck('id');
        $bills = DB::table('invoices')->whereIn('tenancy_id', $tenancyIds);
        $due = (float) (clone $bills)->where('status', '!=', 'paid')->selectRaw('coalesce(sum(total_amount - total_paid), 0) a')->value('a');
        $latest = (clone $bills)->orderByDesc('billing_month')->first(['id', 'total_amount', 'total_paid', 'billing_month']);
        $items = $latest ? DB::table('invoice_items')->where('invoice_id', $latest->id)->selectRaw('item_type t, sum(amount) a')->groupBy('item_type')->pluck('a', 't') : collect();
        $tot = (float) $items->sum();
        $pays = DB::table('payments')->whereIn('tenant_id', $tenantIds)->whereNull('deleted_at');
        $daily = self::daily($pays, 'created_at', 'amount');
        $water = DB::table('water_readings')->whereIn('unit_id', DB::table('tenancies')->whereIn('id', $tenancyIds)->pluck('unit_id'))->orderByDesc('reading_date')->limit(7)->get(['reading_date', 'consumption'])->reverse()->values();

        return [
            'title' => 'My home', 'context' => DB::table('units')->whereIn('id', DB::table('tenancies')->whereIn('id', $tenancyIds)->pluck('unit_id'))->value('unit_number') ? 'House '.DB::table('units')->whereIn('id', DB::table('tenancies')->whereIn('id', $tenancyIds)->pluck('unit_id'))->value('unit_number') : 'Your home',
            'action' => ['label' => 'Pay now', 'url' => route('dashboard').'#bills'],
            'kpi' => ['label' => 'Balance due', 'value' => self::kes($due), 'series' => $daily, 'splits' => [
                ['label' => 'Rent', 'value' => self::pct((float) ($items['rent'] ?? 0), $tot).'%'], ['label' => 'Water', 'value' => self::pct((float) ($items['water'] ?? 0), $tot).'%'],
                ['label' => 'Other', 'value' => ($tot > 0 ? max(0, 100 - self::pct((float) ($items['rent'] ?? 0), $tot) - self::pct((float) ($items['water'] ?? 0), $tot)) : 0).'%']]],
            'ring' => ['label' => 'This bill paid', 'value' => $latest ? self::pct((float) $latest->total_paid, (float) $latest->total_amount).'%' : '—', 'segments' => [
                ['label' => 'Paid', 'value' => (float) ($latest->total_paid ?? 0)], ['label' => 'To pay', 'value' => max(0.0, (float) ($latest->total_amount ?? 0) - (float) ($latest->total_paid ?? 0))]]],
            'mini' => ['label' => 'Paid so far', 'value' => self::kes((float) (clone $pays)->sum('amount')), 'progress' => $latest ? self::pct((float) $latest->total_paid, (float) $latest->total_amount) : 0, 'note' => 'all your receipts', 'url' => null],
            'bars' => ['title' => 'Water used (m³)', 'labels' => $water->map(fn ($w) => Carbon::parse($w->reading_date)->format('M')[0])->all() ?: ['—'], 'values' => $water->map(fn ($w) => (float) $w->consumption)->all() ?: [0],
                'highlight' => max(0, $water->count() - 1), 'footer' => ['label' => 'Bills', 'sub' => 'all time', 'value' => (clone $bills)->count()]],
            'tabs' => [
                ['label' => 'Bills', 'rows' => (clone $bills)->orderByDesc('billing_month')->limit(5)->get(['id', 'billing_month', 'total_amount', 'total_paid', 'status'])
                    ->map(fn ($b) => ['title' => $b->billing_month ? Carbon::parse($b->billing_month)->format('F Y') : 'Bill', 'sub' => 'Bill #'.$b->id, 'tag' => $b->status === 'paid' ? 'Paid' : 'To pay', 'value' => self::kes((float) $b->total_amount), 'url' => null])->all()],
                ['label' => 'Receipts', 'rows' => (clone $pays)->orderByDesc('created_at')->limit(5)->get(['amount', 'payment_method', 'created_at'])
                    ->map(fn ($p) => ['title' => self::kes((float) $p->amount), 'sub' => Carbon::parse($p->created_at)->tz('Africa/Nairobi')->format('D j M Y'), 'tag' => ucfirst((string) $p->payment_method), 'value' => null, 'url' => null])->all()],
            ],
        ];
    }

    private static function meterReader($user): array
    {
        $cid = Modules::companyOf($user);
        $units = self::unitsOf($cid ? (int) $cid : null);
        $total = (clone $units)->count();
        $readings = DB::table('water_readings')->when($cid, fn ($q) => $q->where('company_id', $cid));
        $read = (int) (clone $readings)->where('reading_date', '>=', self::nbo()->startOfMonth()->toDateString())->distinct('unit_id')->count('unit_id');
        $daily = self::daily($readings, 'created_at', null);
        $mine = (int) (clone $readings)->where('recorded_by', $user->id)->where('reading_date', '>=', self::nbo()->startOfMonth()->toDateString())->count();

        return [
            'title' => 'Meter route', 'context' => \App\Models\Company::withoutGlobalScopes()->find($cid)?->name ?? 'Your route', 'action' => ['label' => 'Record a reading', 'url' => route('dashboard').'#readings'],
            'kpi' => ['label' => 'Read this month', 'value' => $read.' of '.$total, 'series' => $daily, 'splits' => [['label' => 'Read', 'value' => $read], ['label' => 'To read', 'value' => max(0, $total - $read)], ['label' => 'By you', 'value' => $mine]]],
            'ring' => ['label' => 'Route done', 'value' => self::pct($read, $total).'%', 'segments' => [['label' => 'Read', 'value' => $read], ['label' => 'To read', 'value' => max(0, $total - $read)]]],
            'mini' => ['label' => 'Your readings', 'value' => $mine, 'progress' => self::pct($mine, max(1, $total)), 'note' => 'this month', 'url' => null],
            'bars' => self::week($daily) + ['title' => 'Readings', 'footer' => ['label' => 'Left to read', 'sub' => self::nbo()->format('F'), 'value' => max(0, $total - $read)]],
            'tabs' => [['label' => 'Latest readings', 'rows' => (clone $readings)->orderByDesc('created_at')->limit(5)->get(['unit_id', 'consumption', 'reading_date'])
                ->map(fn ($r) => ['title' => 'House '.(DB::table('units')->where('id', $r->unit_id)->value('unit_number') ?? $r->unit_id), 'sub' => Carbon::parse($r->reading_date)->format('j M Y'), 'tag' => 'Water', 'value' => rtrim(rtrim(number_format((float) $r->consumption, 1), '0'), '.').' m³', 'url' => null])->all()]],
        ];
    }

    private static function maintenance($user): array
    {
        $cid = Modules::companyOf($user);
        $q = DB::table('maintenances')->when($cid, fn ($w) => $w->where('company_id', $cid));
        $by = (clone $q)->selectRaw('status s, count(*) n')->groupBy('status')->pluck('n', 's');
        $open = (int) (clone $q)->whereNotIn('status', ['completed', 'closed', 'cancelled', 'resolved'])->count();
        $done = (int) (clone $q)->whereIn('status', ['completed', 'closed', 'resolved'])->where('updated_at', '>=', self::nbo()->startOfWeek()->utc())->count();
        $daily = self::daily($q, 'created_at', null);

        return [
            'title' => 'Repairs', 'context' => \App\Models\Company::withoutGlobalScopes()->find($cid)?->name ?? 'Your work', 'action' => ['label' => 'All repairs', 'url' => route('dashboard').'#repairs'],
            'kpi' => ['label' => 'Open repairs', 'value' => $open, 'series' => $daily, 'splits' => [['label' => 'Pending', 'value' => (int) ($by['pending'] ?? 0)], ['label' => 'In progress', 'value' => (int) ($by['in_progress'] ?? 0)], ['label' => 'Done', 'value' => (int) (($by['completed'] ?? 0) + ($by['resolved'] ?? 0))]]],
            'ring' => ['label' => 'Repairs', 'value' => (int) $by->sum(), 'segments' => $by->map(fn ($n, $s) => ['label' => ucfirst(str_replace('_', ' ', (string) $s)), 'value' => (int) $n])->values()->take(4)->all()],
            'mini' => ['label' => 'Done this week', 'value' => $done, 'progress' => self::pct($done, $done + $open), 'note' => $open.' still open', 'url' => null],
            'bars' => self::week($daily) + ['title' => 'New requests', 'footer' => ['label' => 'Open now', 'sub' => 'all properties', 'value' => $open]],
            'tabs' => [['label' => 'Latest requests', 'rows' => (clone $q)->orderByDesc('created_at')->limit(5)->get(['name', 'category', 'status', 'created_at'])
                ->map(fn ($m) => ['title' => $m->name ?: ucfirst((string) $m->category), 'sub' => Carbon::parse($m->created_at)->tz('Africa/Nairobi')->format('D j M'), 'tag' => ucfirst(str_replace('_', ' ', (string) $m->status)), 'value' => null, 'url' => null])->all()]],
        ];
    }

    private static function security($user): array
    {
        $cid = Modules::companyOf($user);
        if (! Schema::hasTable('gate_passes')) {
            return self::blank($user);
        }
        $q = DB::table('gate_passes')->when($cid, fn ($w) => $w->where('company_id', $cid));
        $today = self::nbo()->startOfDay()->utc();
        $inside = (int) (clone $q)->where('is_inside', true)->count();
        $in = (int) (clone $q)->where('checked_in_at', '>=', $today)->count();
        $expected = (int) (clone $q)->where('valid_from', '<=', now())->where('valid_until', '>=', now())->whereNull('checked_in_at')->count();
        $daily = self::daily($q->whereNotNull('checked_in_at'), 'checked_in_at', null);

        return [
            'title' => 'Gate', 'context' => \App\Models\Company::withoutGlobalScopes()->find($cid)?->name ?? 'Your gate', 'action' => ['label' => 'Check a visitor in', 'url' => route('dashboard')],
            'kpi' => ['label' => 'Visitors today', 'value' => $in, 'series' => $daily, 'splits' => [['label' => 'Inside now', 'value' => $inside], ['label' => 'Expected', 'value' => $expected], ['label' => 'This week', 'value' => (int) array_sum(array_slice($daily, -7))]]],
            'ring' => ['label' => 'Inside now', 'value' => $inside, 'segments' => [['label' => 'Inside', 'value' => $inside], ['label' => 'Expected', 'value' => $expected]]],
            'mini' => ['label' => 'Expected', 'value' => $expected, 'progress' => self::pct($in, $in + $expected), 'note' => $in.' arrived today', 'url' => null],
            'bars' => self::week($daily) + ['title' => 'Check-ins', 'footer' => ['label' => 'Inside now', 'sub' => 'right now', 'value' => $inside]],
            'tabs' => [],
        ];
    }
}
