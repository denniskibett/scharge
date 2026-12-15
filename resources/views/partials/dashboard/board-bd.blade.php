{{-- Business Dev board (App\Support\SysadminBoard::bd): what to do today to close businesses. --}}
@php
    $card = 'rounded-3xl bg-white p-6 shadow-[0_1px_2px_rgba(26,18,20,0.04),0_8px_24px_-12px_rgba(26,18,20,0.12)] dark:bg-white/[0.04] dark:shadow-none';
    $h = 'text-base font-semibold text-sc-ink dark:text-white/90';
    $stat = fn ($label, $value, $url = null, $hot = false) => '<a href="'.($url ?? '#').'" class="block '.($hot ? 'rounded-2xl bg-sc-blush p-4 ring-1 ring-sc-line transition hover:ring-sc-rose dark:bg-sc-red/10 dark:ring-sc-red/30' : 'rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(26,18,20,0.04),0_6px_18px_-12px_rgba(26,18,20,0.14)] transition hover:shadow-md dark:bg-white/[0.04] dark:shadow-none').'"><div class="text-xs '.($hot ? 'font-medium text-sc-red' : 'text-gray-500').'">'.e($label).'</div><div class="mt-1 text-2xl font-bold '.($hot ? 'text-sc-red' : 'text-sc-ink dark:text-white/90').'">'.e($value).'</div></a>';
@endphp
<div class="space-y-6">
    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        {!! $stat('Replies waiting', $bd['replies_waiting'], route('crm.inbox.index'), $bd['replies_waiting'] > 0) !!}
        @foreach ($bd['stages'] as $s)
            {!! $stat($s['label'], $s['count'], route('crm.index', ['stage' => $s['key']])) !!}
        @endforeach
        {!! $stat('Won this month', $bd['won_month'], route('crm.index', ['stage' => 'won'])) !!}
    </div>
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        {!! $stat('Emails sent today', number_format($bd['emails_today'])) !!}
        {!! $stat('Emails this week', number_format($bd['emails_week'])) !!}
        {!! $stat('Calls overdue', number_format($bd['calls_due']), route('crm.follow-ups.index'), $bd['calls_due'] > 0) !!}
        {!! $stat('New leads this week', number_format($bd['new_leads_week'])) !!}
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <section class="{{ $card }} xl:col-span-2">
            <h2 class="{{ $h }}">Deals to close</h2>
            <p class="mt-1 text-xs text-gray-500">Furthest along first. Open one to take the next step.</p>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-[11px] uppercase tracking-wide text-gray-400"><tr><th class="py-2 pr-3">Business</th><th class="py-2 pr-3">Stage</th><th class="py-2 pr-3">Next step</th><th class="py-2 pr-3">Account manager</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($bd['deals'] as $d)
                        <tr>
                            <td class="py-2 pr-3"><a class="font-medium text-gray-800 hover:text-sc-red dark:text-white/90" href="{{ route('crm.companies.show', $d['id']) }}">{{ $d['name'] }}</a>@if ($d['reply_waiting'])<span class="ml-2 rounded-full bg-sc-blush px-2 py-0.5 text-xs font-medium text-sc-red">replied</span>@endif</td>
                            <td class="py-2 pr-3">@include('crm.partials.stage-badge', ['stage' => $d['stage_key']])</td>
                            <td class="py-2 pr-3 text-gray-600 dark:text-gray-300">{{ $d['next'] ?? 'No next step set' }}</td>
                            <td class="py-2 pr-3 text-gray-600 dark:text-gray-300">{{ $d['owner'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-500">No open deals yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <div class="space-y-6">
            <section class="{{ $card }}">
                <h2 class="{{ $h }}">Replies waiting</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm dark:divide-gray-800">
                    @forelse ($bd['replies'] as $r)
                        <li class="py-2"><a class="font-medium hover:text-sc-red" href="{{ route('crm.companies.show', $r['id']) }}">{{ $r['name'] }}</a><div class="text-xs text-gray-500">{{ $r['stage'] }} · {{ $r['owner'] }}</div></li>
                    @empty
                        <li class="py-2 text-gray-500">Nobody is waiting for us.</li>
                    @endforelse
                </ul>
            </section>
            <section class="{{ $card }}">
                <h2 class="{{ $h }}">Demos</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm dark:divide-gray-800">
                    @forelse ($bd['demos'] as $d)
                        <li class="py-2"><a class="font-medium hover:text-sc-red" href="{{ route('crm.companies.show', $d['company_id']) }}">{{ $d['company'] }}</a><div class="text-xs text-gray-500">{{ $d['when'] }}</div></li>
                    @empty
                        <li class="py-2 text-gray-500">No demos booked.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>

    {{-- The CRM's own rows (crm.partials.follow-up-row), with their Done / Missed / reschedule forms: work them from here. --}}
    @php
        $dueRows = \App\Modules\CRM\Models\CrmFollowUp::with(['company:id,name,tier,crm_stage', 'contact:id,name,phone,email', 'assignee:id,name'])
            ->whereIn('status', ['open', 'scheduled'])->whereIn('type', array_merge(\App\Modules\CRM\Models\CrmFollowUp::ACTION_TYPES, ['demo']))
            ->whereNotNull('company_id')->where('due_at', '<=', now()->endOfDay())
            ->orderByRaw("case type when 'demo' then 0 when 'email' then 1 else 2 end")->orderByDesc('due_at')->limit(10)->get();
        $requestRows = \App\Modules\CRM\Models\CrmFollowUp::with(['company:id,name,tier,crm_stage', 'contact:id,name,phone,email', 'assignee:id,name'])
            ->whereIn('status', ['open', 'scheduled'])->whereIn('type', array_diff(array_keys(\App\Modules\CRM\Models\CrmFollowUp::REQUEST_TYPES), ['listing_alert']))
            ->orderBy('due_at')->limit(8)->get();
    @endphp
    <div class="grid gap-6 xl:grid-cols-2">
        <section class="{{ $card }} space-y-3">
            <div class="flex items-center justify-between"><h2 class="{{ $h }}">Follow-ups due</h2><a href="{{ route('crm.follow-ups.index') }}" class="text-xs font-medium text-sc-red hover:text-sc-deep">All follow-ups</a></div>
            <p class="text-xs text-gray-500">Demos and emails first, then calls. Mark each one done here.</p>
            @forelse ($dueRows as $followUp)
                @include('crm.partials.follow-up-row', ['followUp' => $followUp, 'showCompany' => true])
            @empty
                <p class="text-sm text-gray-500">Nothing due today.</p>
            @endforelse
        </section>
        <section class="{{ $card }} space-y-3">
            <div class="flex items-center justify-between"><h2 class="{{ $h }}">Requests</h2><a href="{{ route('crm.requests.index') }}" class="text-xs font-medium text-sc-red hover:text-sc-deep">All requests</a></div>
            <p class="text-xs text-gray-500">Demo bookings, API key and listing requests waiting for us.</p>
            @forelse ($requestRows as $followUp)
                @include('crm.partials.follow-up-row', ['followUp' => $followUp, 'showCompany' => true])
            @empty
                <p class="text-sm text-gray-500">No open requests.</p>
            @endforelse
        </section>
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="{{ $card }}">
            <h2 class="{{ $h }}">Onboarding</h2>
            <p class="mt-1 text-xs text-gray-500">Businesses set up from a demo that have not opened full access yet.</p>
            <ul class="mt-3 space-y-3 text-sm">
                @forelse ($bd['onboarding'] as $o)
                    <li><div class="flex justify-between"><a class="font-medium hover:text-sc-red" href="{{ route('crm.companies.show', $o['id']) }}">{{ $o['name'] }}</a><span class="text-xs text-gray-500">{{ $o['percent'] }}%</span></div>
                        <div class="mt-1 h-1.5 rounded-full bg-gray-100 dark:bg-gray-800"><div class="h-1.5 rounded-full bg-sc-red" style="width: {{ $o['percent'] }}%"></div></div>
                        <div class="mt-1 text-xs text-gray-500">Next: {{ $o['next'] }} · {{ $o['units'] }}{{ $o['expected'] ? ' of '.$o['expected'] : '' }} units</div></li>
                @empty
                    <li class="text-gray-500">No business is mid-onboarding.</li>
                @endforelse
            </ul>
        </section>
        <section class="{{ $card }}">
            <h2 class="{{ $h }}">Account managers</h2>
            <table class="mt-3 w-full text-left text-sm">
                <thead class="text-[11px] uppercase tracking-wide text-gray-400"><tr><th class="py-1">Name</th><th class="py-1">Open deals</th><th class="py-1">Replies waiting</th><th class="py-1">Emails this week</th><th class="py-1">Won this month</th></tr></thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($bd['team'] as $t)
                    <tr><td class="py-2 font-medium">{{ $t['name'] }}</td><td>{{ $t['deals'] }}</td><td class="{{ $t['replies'] ? 'font-semibold text-sc-red' : '' }}">{{ $t['replies'] }}</td><td>{{ number_format($t['emails_week']) }}</td><td>{{ $t['won_month'] }}</td></tr>
                @empty
                    <tr><td colspan="5" class="py-3 text-gray-500">No account managers yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    </div>
</div>
