<?php

namespace App\Support;

use App\Models\Company;
use App\Services\Settlement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sysadmin's two boards, on the web dashboard and in the app (GET /api/v1/app/board/ops|bd):
 *  - OPS: the current state of every client's properties (units, occupancy, collections, arrears, repairs, how money moves).
 *  - Business Dev: closing businesses (deals by stage, replies waiting, demos, onboarding, outreach, account managers).
 * Aggregate queries only: the CRM has ~190k prospects.
 */
class SysadminBoard
{
    public const DEAL_STAGES = ['qualified' => 'Qualified', 'demo_booked' => 'Demo booked', 'proposal' => 'Proposal', 'negotiation' => 'Negotiation'];

    public static function ops(): array
    {
        $monthStart = now('Africa/Nairobi')->startOfMonth()->utc();
        $month = now('Africa/Nairobi')->format('Y-m');
        $clients = Company::withoutGlobalScope('customers')->where('lifecycle', '!=', 'prospect')->orderBy('name')->get(['id', 'name', 'crm_stage', 'owner_id', 'crm_profile']);
        $rows = [];
        $prepared = [];
        foreach ($clients as $c) {
            $propertyIds = DB::table('properties')->where('company_id', $c->id)->pluck('id');
            $units = DB::table('units')->where(fn ($q) => $q->whereIn('property_id', $propertyIds)->when(Schema::hasColumn('units', 'company_id'), fn ($w) => $w->orWhere('company_id', $c->id)));
            $unitCount = (clone $units)->count();
            // Accounts set up ahead from the map (TentativeAccount) are not clients until they add units: counted apart.
            if ($unitCount === 0 && $c->profile('tentative_account')) {
                $prepared[] = ['id' => $c->id, 'name' => $c->name, 'properties' => $propertyIds->count()];

                continue;
            }
            $occupied = (clone $units)->where('status', 'occupied')->count();
            $invoices = DB::table('invoices')->where('company_id', $c->id);
            $collected = (float) DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->where('invoices.company_id', $c->id)
                ->whereNull('payments.deleted_at')->where('payments.created_at', '>=', $monthStart)->sum('payments.amount');
            $billed = (float) (clone $invoices)->where('billing_month', 'like', $month.'%')->sum('total_amount');
            $arrears = (float) (clone $invoices)->where('status', '!=', 'paid')->selectRaw('coalesce(sum(total_amount - total_paid), 0) as a')->value('a');
            $repairs = Schema::hasTable('maintenances') ? DB::table('maintenances')->where('company_id', $c->id)->whereNotIn('status', ['completed', 'closed', 'cancelled', 'resolved'])->count() : 0;
            $lastReading = Schema::hasTable('water_readings') ? DB::table('water_readings')->where('company_id', $c->id)->max('reading_date') : null;
            $lastInvoice = (clone $invoices)->max('billing_month');
            $scharge = DB::table('subscription_invoices as i')->join('company_subscriptions as s', 's.id', '=', 'i.company_subscription_id')
                ->where('s.company_id', $c->id)->whereIn('i.status', ['pending', 'failed'])->selectRaw('coalesce(sum(i.amount), 0) a, min(i.due_date) d')->first();
            $rows[] = [
                'id' => $c->id, 'name' => $c->name, 'properties' => $propertyIds->count(), 'units' => $unitCount, 'occupied' => $occupied,
                'vacant' => max(0, $unitCount - $occupied), 'occupancy' => $unitCount ? (int) round($occupied / $unitCount * 100) : 0,
                'collected_month' => $collected, 'billed_month' => $billed, 'arrears' => max(0.0, $arrears), 'repairs_open' => $repairs,
                'last_reading' => $lastReading ? Carbon::parse($lastReading)->format('j M Y') : null, 'last_invoice_month' => $lastInvoice ? Carbon::parse($lastInvoice)->format('M Y') : null,
                'money' => self::moneyMode($c->id), 'scharge_due' => (float) ($scharge->a ?? 0), 'scharge_due_date' => $scharge->d ?? null,
                'stale' => ! $lastInvoice || Carbon::parse($lastInvoice)->lt(now()->subMonths(2)->startOfMonth()),
            ];
        }
        $sum = fn ($k) => array_sum(array_column($rows, $k));

        return [
            'prepared' => $prepared,
            'totals' => ['clients' => count($rows), 'prepared' => count($prepared), 'properties' => $sum('properties'), 'units' => $sum('units'), 'occupied' => $sum('occupied'), 'vacant' => $sum('vacant'),
                'occupancy' => $sum('units') ? (int) round($sum('occupied') / $sum('units') * 100) : 0, 'collected_month' => $sum('collected_month'),
                'arrears' => $sum('arrears'), 'repairs_open' => $sum('repairs_open'), 'scharge_due' => $sum('scharge_due')],
            'clients' => $rows,
            'alerts' => self::opsAlerts($rows),
        ];
    }

    /** How the client's money moves, in a few words. */
    public static function moneyMode(int $companyId): string
    {
        if (Settlement::onCash($companyId)) {
            return 'Cash';
        }
        if (Settlement::collectsOwn($companyId)) {
            return 'Own Paybill';
        }
        return match (Settlement::pricing($companyId)) {
            'collection' => 'Our rails · '.rtrim(rtrim(number_format(Settlement::processingPercent(), 2), '0'), '.').'%',
            'subscription' => 'Our rails · per unit',
            default => Settlement::onRails($companyId) ? 'Our rails' : 'Not set up',
        };
    }

    private static function opsAlerts(array $rows): array
    {
        $alerts = [];
        foreach (\App\Http\Controllers\MoneySettingsController::noDestination() as $r) {
            $alerts[] = ['level' => 'warn', 'text' => $r['company']->name.': KES '.number_format($r['waiting']).' collected with no payout destination', 'url' => route('system.money')];
        }
        foreach ($rows as $r) {
            if ($r['scharge_due'] > 0 && $r['scharge_due_date'] && Carbon::parse($r['scharge_due_date'])->lt(now()->addDays(5))) {
                $alerts[] = ['level' => Carbon::parse($r['scharge_due_date'])->isPast() ? 'bad' : 'warn', 'text' => $r['name'].': scharge bill KES '.number_format($r['scharge_due']).' due '.Carbon::parse($r['scharge_due_date'])->format('j M'), 'url' => route('admin.companies.show', $r['id'])];
            }
            if ($r['units'] && $r['stale']) {
                $alerts[] = ['level' => 'info', 'text' => $r['name'].': no tenant bills since '.($r['last_invoice_month'] ?? 'ever'), 'url' => route('admin.companies.show', $r['id'])];
            }
        }
        if (\App\Services\RentAdvance::installed() && ($n = DB::table('rent_advances')->where('status', 'requested')->count())) {
            $alerts[] = ['level' => 'warn', 'text' => $n.' rent advance request'.($n > 1 ? 's' : '').' waiting for a decision', 'url' => route('system.money')];
        }

        return $alerts;
    }

    public static function bd(): array
    {
        $weekStart = now('Africa/Nairobi')->startOfWeek()->utc();
        $today = now('Africa/Nairobi')->startOfDay()->utc();
        $monthStart = now('Africa/Nairobi')->startOfMonth()->utc();
        $all = Company::withoutGlobalScope('customers');
        $stageCounts = (clone $all)->whereIn('crm_stage', array_keys(self::DEAL_STAGES))->selectRaw('crm_stage, count(*) n')->groupBy('crm_stage')->pluck('n', 'crm_stage');
        $owners = DB::table('users')->whereIn('id', (clone $all)->whereNotNull('owner_id')->whereIn('crm_stage', array_keys(self::DEAL_STAGES))->distinct()->pluck('owner_id'))->pluck('name', 'id');
        $deals = (clone $all)->whereIn('crm_stage', array_keys(self::DEAL_STAGES))
            ->orderByRaw("case crm_stage when 'negotiation' then 1 when 'proposal' then 2 when 'demo_booked' then 3 else 4 end")->orderByDesc('updated_at')->limit(30)
            ->get(['id', 'name', 'crm_stage', 'owner_id', 'reply_pending', 'updated_at', 'lifecycle'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'stage' => self::DEAL_STAGES[$c->crm_stage] ?? $c->crm_stage, 'stage_key' => $c->crm_stage,
                'owner' => $owners[$c->owner_id] ?? 'Unassigned', 'reply_waiting' => (bool) $c->reply_pending, 'customer' => $c->lifecycle !== 'prospect',
                'next' => self::nextStep($c->id), 'touched' => $c->updated_at ? Carbon::parse($c->updated_at)->diffForHumans() : null])->values()->all();
        $replies = (clone $all)->where('reply_pending', true)->orderByDesc('updated_at')->limit(15)->get(['id', 'name', 'owner_id', 'crm_stage'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'stage' => Company::CRM_STAGES[$c->crm_stage] ?? '—', 'owner' => DB::table('users')->where('id', $c->owner_id)->value('name') ?? 'Unassigned'])->all();
        $fu = DB::table('crm_follow_ups');
        $demos = (clone $fu)->where('type', 'demo')->whereIn('status', ['open', 'scheduled'])->orderBy('due_at')->limit(10)->get(['company_id', 'title', 'due_at'])
            ->map(fn ($d) => ['company_id' => $d->company_id, 'company' => DB::table('companies')->where('id', $d->company_id)->value('name'), 'title' => $d->title, 'when' => $d->due_at ? Carbon::parse($d->due_at)->tz('Africa/Nairobi')->format('D j M, H:i') : 'not set'])->all();
        $onboarding = [];
        foreach (Company::withoutGlobalScope('customers')->where('lifecycle', '!=', 'prospect')->get() as $c) {
            if (! $c->profile('setup.started_at') || $c->profile('setup.finished_at')) {
                continue;
            }
            $p = \App\Modules\CRM\Services\DemoOnboarding::progress($c);
            $next = collect($p['steps'])->firstWhere('done', false);
            $onboarding[] = ['id' => $c->id, 'name' => $c->name, 'percent' => $p['percent'], 'next' => $next['label'] ?? 'Open full access', 'units' => $p['units'], 'expected' => $p['expected']];
        }
        $emails = fn ($from) => (clone $fu)->where('type', 'email')->where('status', 'done')->where('done_at', '>=', $from)->count();
        $team = DB::table('users')->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', ['account_manager', 'sales'])->distinct()->get(['users.id', 'users.name'])
            ->map(fn ($u) => ['name' => $u->name, 'deals' => (clone $all)->where('owner_id', $u->id)->whereIn('crm_stage', array_keys(self::DEAL_STAGES))->count(),
                'replies' => (clone $all)->where('owner_id', $u->id)->where('reply_pending', true)->count(),
                'emails_week' => (clone $fu)->where('type', 'email')->where('status', 'done')->where('done_at', '>=', $weekStart)->where(fn ($q) => $q->where('user_id', $u->id)->orWhere('assigned_to', $u->id))->count(),
                'won_month' => (clone $all)->where('owner_id', $u->id)->where('crm_stage', 'won')->where('updated_at', '>=', $monthStart)->count()])->sortByDesc('deals')->values()->all();

        return [
            'stages' => collect(self::DEAL_STAGES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => (int) ($stageCounts[$key] ?? 0)])->values()->all(),
            'won_month' => (clone $all)->where('crm_stage', 'won')->where('updated_at', '>=', $monthStart)->count(),
            'replies_waiting' => (clone $all)->where('reply_pending', true)->count(),
            'emails_today' => $emails($today), 'emails_week' => $emails($weekStart),
            'calls_due' => (clone $fu)->where('type', 'call')->where('status', 'open')->where('due_at', '<=', now())->count(),
            'new_leads_week' => (clone $fu)->where('type', 'demo')->where('created_at', '>=', $weekStart)->count()
                + (Schema::hasTable('waitlist_entries') ? DB::table('waitlist_entries')->where('created_at', '>=', $weekStart)->count() : 0),
            'deals' => $deals, 'replies' => $replies, 'demos' => $demos, 'onboarding' => $onboarding, 'team' => $team,
        ];
    }

    /** The next open follow-up on a deal, in a few words. */
    private static function nextStep(int $companyId): ?string
    {
        $f = DB::table('crm_follow_ups')->where('company_id', $companyId)->whereIn('status', ['open', 'scheduled'])->whereNotIn('type', ['import', 'note', 'stage'])->orderBy('due_at')->first(['type', 'title', 'due_at']);

        return $f ? trim(($f->title ?: ucfirst($f->type)).($f->due_at ? ' · '.Carbon::parse($f->due_at)->tz('Africa/Nairobi')->format('j M') : '')) : null;
    }
}
