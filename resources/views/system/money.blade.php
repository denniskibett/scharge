@extends('layouts.app')

{{-- System › Money (MoneySettingsController): rent advances, settlement rules, payout destinations, moving own-Paybill clients onto scharge's rails. --}}
@section('content')
@php
    $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]';
    $h = 'text-base font-semibold text-gray-800 dark:text-white/90';
    $field = 'h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:text-white/90';
    $lbl = 'mb-1 block text-xs font-medium text-gray-600 dark:text-gray-400';
    $btn = 'rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600 disabled:opacity-40';
    $ghost = 'rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300';
    $limits = (array) config('credit.limits', []);
    $terms = \App\Services\RentAdvance::terms();
    $kes = fn ($v) => 'KES '.number_format((float) $v);
@endphp
<div class="space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-gray-800 dark:text-white/90">Money settings</h1>
        <p class="mt-1 text-sm text-gray-500">Rent advances and settlements. Changes apply as soon as you save; nothing needs a new release.@if ($saved) Last saved {{ \Illuminate\Support\Carbon::parse($saved->get('saved_at'))->tz('Africa/Nairobi')->format('j M Y H:i') }}.@endif</p>
    </div>

    @if (session('success'))<div class="rounded-lg bg-green-50 p-3 text-sm text-green-700 dark:bg-green-500/10 dark:text-green-400">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-400">{{ $errors->first() }}</div>@endif

    @if ($noDestination)
    <section class="{{ $card }}">
        <h2 class="{{ $h }}">Collections waiting: no payout destination</h2>
        <p class="mt-1 text-sm text-gray-500">These clients have rent on scharge's rails but nowhere to settle it, so every settlement skips them. Set where they are paid.</p>
        <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-800">
            @foreach ($noDestination as $r)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><b>{{ $r['company']->name }}</b> · {{ $kes($r['waiting']) }} waiting ({{ $r['n'] }} payments)</span>
                    <span class="flex gap-2"><a href="{{ route('integrations.index', ['company' => $r['company']->id]) }}#sharet_payouts" class="{{ $ghost }}">Set payout destination</a>
                    <form method="POST" action="{{ route('system.money.cash', $r['company']->id) }}">@csrf<button class="{{ $ghost }}">Put on cash</button></form></span></li>
            @endforeach
        </ul>
    </section>
    @endif

    <section class="{{ $card }} space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="{{ $h }}">Clients on our rails</h2>
            @if (\App\Services\SettlementRoutes::installed())
            <form method="GET" action="{{ route('billing.settlement') }}" class="flex gap-2"><select name="company" class="{{ $field }}" style="max-width:16rem" required><option value="">Any client's accounts &amp; properties…</option>@foreach ($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select><button class="{{ $ghost }}">Open</button></form>
            @endif
        </div>
        @forelse ($railClients as $r)
            <form method="POST" action="{{ route('system.money.pricing', $r['company']->id) }}" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-100 p-3 text-sm dark:border-gray-800">
                @csrf
                <span><b>{{ $r['company']->name }}</b> · {{ $r['pricing'] === 'subscription' ? 'KES '.number_format($r['rate']).' per paid unit a month' : rtrim(rtrim(number_format(\App\Services\Settlement::processingPercent(), 2), '0'), '.').'% of collections' }}@if ($r['pricing'] === 'subscription' && $r['rate'] <= 0) <span class="text-red-600">· no price per unit set</span>@endif</span>
                <span class="flex gap-2">@if (\App\Services\SettlementRoutes::installed())<a href="{{ route('billing.settlement', ['company' => $r['company']->id]) }}" class="{{ $ghost }}">Accounts &amp; properties</a>@endif<select name="pricing" class="{{ $field }}" style="max-width:14rem"><option value="default" @selected(! $r['chosen'])>Default</option><option value="collection" @selected($r['chosen'] === 'collection')>Rent collection</option><option value="subscription" @selected($r['chosen'] === 'subscription')>Per unit per month</option></select><button class="{{ $ghost }}">Save</button></span>
            </form>
        @empty
            <p class="text-sm text-gray-500">No client is on our rails with a payout destination yet.</p>
        @endforelse
    </section>

    <section class="{{ $card }} space-y-3">
        <h2 class="{{ $h }}">On cash</h2>
        <p class="text-sm text-gray-500">Clients whose tenants pay rent and water in cash, recorded in scharge. Settlements skip them. Their scharge bill is not affected: it is still due and paid on Billing (Sharet Pay or wallet). When real tenant payments start coming through scharge, move them back.</p>
        @foreach ($onCash as $r)
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-100 p-3 text-sm dark:border-gray-800">
                <div><b>{{ $r['company']->name }}</b> · on cash since {{ $r['since']->tz('Africa/Nairobi')->format('j M Y') }}@if ($r['reason']) · {{ $r['reason'] }}@endif
                    <div class="text-xs {{ $r['payments'] ? 'font-medium text-green-600' : 'text-gray-500' }}">{{ $r['payments'] ? $r['payments'].' payment'.($r['payments'] > 1 ? 's' : '').' through scharge since ('.$kes($r['amount']).'): ready to move back?' : 'No payments through scharge since.' }}</div></div>
                <form method="POST" action="{{ route('system.money.cash', $r['company']->id) }}" onsubmit="return confirm('Put {{ addslashes($r['company']->name) }} back on system payments?')">@csrf<input type="hidden" name="to" value="system"><button class="{{ $ghost }}">Back to system payments</button></form>
            </div>
        @endforeach
        <form method="POST" x-data="{ id: '' }" :action="'{{ url('/system/money') }}/' + id + '/cash'" class="flex flex-wrap gap-2">
            @csrf
            <select x-model="id" class="{{ $field }}" style="max-width:20rem"><option value="">Choose a client…</option>@foreach ($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
            <input name="reason" placeholder="Why (optional)" class="{{ $field }}" style="max-width:16rem">
            <button class="{{ $ghost }}" :disabled="!id">Put on cash</button>
        </form>
    </section>

    <form method="POST" action="{{ route('system.money.update') }}" class="space-y-6">
        @csrf
        <section class="{{ $card }} space-y-4">
            <h2 class="{{ $h }}">Rent advances</h2>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="credit_enabled" value="1" @checked(config('credit.enabled'))> Offer rent advances to clients who collect through scharge</label>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="{{ $lbl }}">Interest, % a month (simple, on the amount)</label><input name="rate_monthly" type="number" step="0.1" value="{{ config('credit.rate_monthly') }}" class="{{ $field }}"></div>
                <div><label class="{{ $lbl }}">Smallest advance (KES)</label><input name="minimum" type="number" step="500" value="{{ (int) config('credit.minimum') }}" class="{{ $field }}"></div>
                <div><label class="{{ $lbl }}">Default term (months)</label><input name="term_months" type="number" min="1" max="12" value="{{ config('credit.term_months') }}" class="{{ $field }}"></div>
            </div>
            <div>
                <span class="{{ $lbl }}">Terms the client can choose</span>
                <div class="flex flex-wrap gap-3 text-sm">@foreach (range(1, 12) as $m)<label class="flex items-center gap-1"><input type="checkbox" name="terms[]" value="{{ $m }}" @checked(in_array($m, $terms, true))> {{ $m }}</label>@endforeach</div>
            </div>
            <div>
                <span class="{{ $lbl }}">Limit: share of average monthly collections, by months collected through scharge (leave blank to skip)</span>
                <div class="grid gap-3 sm:grid-cols-6">
                    @foreach (range(1, 12) as $m)
                        <div><label class="text-xs text-gray-500">{{ $m }} month{{ $m > 1 ? 's' : '' }}</label><input name="limits[{{ $m }}]" type="number" step="1" min="0" max="100" value="{{ $limits[$m] ?? '' }}" placeholder="%" class="{{ $field }}"></div>
                    @endforeach
                </div>
            </div>
            @php $q = \App\Services\RentAdvance::quote(100000); @endphp
            <p class="text-xs text-gray-500">Now: KES 100,000 over {{ $q['term'] }} months = {{ $kes($q['total']) }} ({{ $kes($q['instalment']) }} a month).</p>
        </section>

        <section class="{{ $card }} space-y-4">
            <h2 class="{{ $h }}">How clients on our rails pay</h2>
            <p class="text-sm text-gray-500">For clients whose money scharge collects and settles (on our rails, not on cash, not their own Paybill, with a payout destination). Nothing is billed: fees come off each settlement. <b>Rent collection</b>: the processing fee on everything collected through the landlord (rent, water, service charge and other bills), plus the transaction charge (untick below to drop it). <b>Per unit per month</b>: the per-unit monthly fee for each house that paid, once a month, plus the transaction charge. Expense management and payroll are included.</p>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="processing_enabled" value="1" @checked(config('settlement.processing.enabled'))> Take scharge's fees from collections for clients on our rails (off = bill them by invoice)</label>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="{{ $lbl }}">Processing fee (% of everything collected)</label><input name="processing_percent" type="number" step="0.05" min="0" max="10" value="{{ config('settlement.processing.percent') }}" class="{{ $field }}"></div>
                <div class="flex items-end"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="add_transaction_charge" value="1" @checked(config('settlement.processing.add_transaction_charge'))> Also add the transaction charge for rent collection</label></div>
                <div><label class="{{ $lbl }}">New clients on our rails pay by</label><select name="default_pricing" class="{{ $field }}"><option value="collection" @selected(config('settlement.processing.default_pricing') !== 'subscription')>Rent collection (processing fee)</option><option value="subscription" @selected(config('settlement.processing.default_pricing') === 'subscription')>Per unit per month (paid units)</option></select></div>
            </div>
        </section>

        <section class="{{ $card }} space-y-4">
            <h2 class="{{ $h }}">SMS and AI (billed on the 1st, taken from settlements)</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="{{ $lbl }}">SMS included per unit per month</label><input name="sms_included" type="number" min="0" max="100" value="{{ config('packages.sms.included_per_unit') }}" class="{{ $field }}"></div>
                <div><label class="{{ $lbl }}">Price per extra SMS (KES)</label><input name="sms_price" type="number" step="0.1" min="0" value="{{ config('packages.sms.extra_price') }}" class="{{ $field }}"></div>
                <div><label class="{{ $lbl }}">AI assistant per user per month (KES)</label><input name="ai_seat_price" type="number" step="100" min="0" value="{{ config('packages.ai_seat.price') }}" class="{{ $field }}"></div>
            </div>
        </section>

        <section class="{{ $card }} space-y-4">
            <h2 class="{{ $h }}">Settlements</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="{{ $lbl }}">Settle every (hours)</label><input name="sweep_every_hours" type="number" min="1" max="12" value="{{ config('settlement.sweep_every_hours') }}" class="{{ $field }}"></div>
                <div><label class="{{ $lbl }}">Markup on Sharet Pay's cost (%)</label><input name="markup_percent" type="number" step="1" value="{{ config('settlement.charges.markup_percent') }}" class="{{ $field }}"></div>
                <div><label class="{{ $lbl }}">Sharet business account pays (% of the charge)</label><input name="sharet_business_share" type="number" step="1" value="{{ round((float) config('settlement.charges.sharet_business_share') * 100) }}" class="{{ $field }}"></div>
            </div>
            <div>
                <span class="{{ $lbl }}">Settlement hours, Nairobi (blank = no settlements that day)</span>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($days as $n => $day)
                        @php $hh = config('settlement.hours.'.$n); @endphp
                        <div class="flex items-center gap-2 text-sm"><span class="w-24">{{ $day }}</span>
                            <input name="hours[{{ $n }}][from]" type="number" min="0" max="23" value="{{ $hh[0] ?? '' }}" class="{{ $field }}" style="max-width:5rem"> to
                            <input name="hours[{{ $n }}][to]" type="number" min="0" max="23" value="{{ $hh[1] ?? '' }}" class="{{ $field }}" style="max-width:5rem"></div>
                    @endforeach
                </div>
            </div>
            <div class="space-y-2 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="charges_enabled" value="1" @checked(config('settlement.charges.enabled'))> Charge each settlement Sharet Pay's real cost plus the markup (off = the old flat fee)</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="deduct_subscription" value="1" @checked(config('settlement.deduct_subscription'))> Take unpaid scharge bills from collections</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="notify" value="1" @checked(config('settlement.notify'))> Email the client after each settlement</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="rails_for_all" value="1" @checked(config('settlement.rails_for_all'))> Move <b>every</b> own-Paybill client onto scharge's rails at once (white label excluded). Better: move them one by one below, after sending the notice.</label>
            </div>
        </section>
        <button class="{{ $btn }}">Save money settings</button>
    </form>

    <section class="{{ $card }} space-y-4">
        <h2 class="{{ $h }}">Own-Paybill clients: move onto scharge's rails</h2>
        <p class="text-sm text-gray-500">These clients collect straight into their own Paybill. To move one: check the notice, send it, set where they are settled, then press Move. You can move them back at any time.</p>
        @forelse ($ownPaybill as $r)
            @php $st = $r['state']; $c = $r['company']; @endphp
            <div class="rounded-lg border border-gray-100 p-4 text-sm dark:border-gray-800" x-data="{ open: false }">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div><b>{{ $c->name }}</b>@if ($r['shortcode']) · Paybill {{ $r['shortcode'] }}@endif
                        <div class="text-xs text-gray-500">
                            @if ($st?->get('moved_at')) On scharge's rails since {{ \Illuminate\Support\Carbon::parse($st->get('moved_at'))->tz('Africa/Nairobi')->format('j M Y') }}.
                            @elseif ($st?->get('notice_at')) Told on {{ \Illuminate\Support\Carbon::parse($st->get('notice_at'))->tz('Africa/Nairobi')->format('j M Y H:i') }} ({{ implode(', ', (array) $st->get('notice_to')) }}).
                            @else Not told yet. @endif
                            Payout destination: {!! $r['destination'] ? 'set' : '<a class="text-brand-500" href="'.route('integrations.index', ['company' => $c->id]).'#sharet_payouts">not set</a>' !!}.
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @unless ($st?->get('moved_at'))
                            <button type="button" class="{{ $ghost }}" @click="open = !open">{{ $st?->get('notice_at') ? 'Send notice again' : 'Write notice' }}</button>
                            <form method="POST" action="{{ route('system.money.move', $c->id) }}" onsubmit="return confirm('Move {{ addslashes($c->name) }} onto scharge\'s rails now?')">@csrf<button class="{{ $btn }}" @disabled(! $st?->get('notice_at') || ! $r['destination'])>Move to our rails</button></form>
                        @else
                            <form method="POST" action="{{ route('system.money.move', $c->id) }}" onsubmit="return confirm('Put {{ addslashes($c->name) }} back on its own Paybill?')">@csrf<input type="hidden" name="to" value="own"><button class="{{ $ghost }}">Move back to own Paybill</button></form>
                        @endunless
                    </div>
                </div>
                <form method="POST" action="{{ route('system.money.notice', $c->id) }}" class="mt-3 space-y-2" x-show="open" x-cloak onsubmit="return confirm('Email this notice to {{ addslashes(implode(', ', $r['payers']) ?: 'nobody') }}?')">
                    @csrf
                    <p class="text-xs text-gray-500">Goes to: {{ implode(', ', $r['payers']) ?: 'no admin or accountant with an email address' }}</p>
                    <input name="subject" value="{{ $r['notice']['subject'] }}" class="{{ $field }}">
                    <textarea name="body" rows="14" class="w-full rounded-lg border border-gray-300 bg-transparent p-3 text-sm dark:border-gray-700 dark:text-white/90">{{ $r['notice']['body'] }}</textarea>
                    <button class="{{ $btn }}" @disabled(! $r['payers'])>Send notice</button>
                </form>
            </div>
        @empty
            <p class="text-sm text-gray-500">No own-Paybill clients outside white label.</p>
        @endforelse
    </section>
</div>
@endsection
