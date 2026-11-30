@extends('layouts.app')

{{-- Billing › Accounts & properties (SettlementAccountsController, App\Services\SettlementRoutes). --}}
@section('content')
@php
    $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]';
    $h = 'text-base font-semibold text-gray-800 dark:text-white/90';
    $field = 'h-10 w-full rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
    $lbl = 'mb-1 block text-xs font-medium text-gray-600 dark:text-gray-400';
    $btn = 'rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600';
    $ghost = 'rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300';
    $q = $staff ? ['company' => $company->id] : [];
    $pct = rtrim(rtrim(number_format(\App\Services\Settlement::processingPercent(), 2), '0'), '.');
    $models = ['collection' => 'Rent collection ('.$pct.'% of what we collect)', 'subscription' => 'Per unit per month (houses that paid)'];
    $charges = ['default' => 'Everything else'] + \App\Services\SettlementRoutes::CHARGES;
    $mainLabel = $main ? \App\Support\CompanyLedger::destinationLabel($main) : null;
    $accOptions = fn ($selected) => '<option value="">'.e($mainLabel ? 'Main account ('.$mainLabel.')' : 'Main account').'</option>'
        .$accounts->map(fn ($a) => '<option value="'.$a->id.'"'.((int) $selected === (int) $a->id ? ' selected' : '').'>'.e($a->label).'</option>')->implode('');
@endphp
<div class="space-y-6">
    <div>
        <a href="{{ $staff ? route('system.money') : route('billing.index') }}" class="text-sm text-brand-500">← {{ $staff ? 'Money settings' : 'Billing' }}</a>
        <h1 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">Accounts &amp; properties @if ($staff)<span class="ml-2 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-gray-300">{{ $company->name }} · staff</span>@endif</h1>
        <p class="mt-1 text-sm text-gray-500">Send each charge to its own account (rent to the rent account, garbage to the garbage account…) and choose per property how you pay scharge. Every settlement then pays each account separately, every 2 hours in settlement hours.</p>
    </div>
    @if (session('success'))<div class="rounded-lg bg-green-50 p-3 text-sm text-green-700 dark:bg-green-500/10 dark:text-green-400">{{ session('success') }}</div>@endif
    @if ($errors->any())<div class="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-400">{{ $errors->first() }}</div>@endif
    @if ($onCash)
        <div class="rounded-lg bg-orange-50 p-3 text-sm text-orange-700 dark:bg-orange-500/10 dark:text-orange-300">This account is on cash: nothing is settled through scharge until it is moved back to system payments. You can still set things up here.</div>
    @elseif ($ownPaybill)
        <div class="rounded-lg bg-orange-50 p-3 text-sm text-orange-700 dark:bg-orange-500/10 dark:text-orange-300">Rent goes straight to your own Paybill, so scharge settles nothing yet. These accounts apply once your collections come through scharge.</div>
    @endif

    {{-- 1. Accounts --}}
    <section class="{{ $card }} space-y-4" x-data="{ edit: null, type: 'paybill' }">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="{{ $h }}">Your settlement accounts</h2>
            <button type="button" class="{{ $btn }}" @click="edit = { id: '', label: '', type: 'paybill' }; type = 'paybill'">Add an account</button>
        </div>
        <p class="text-sm text-gray-500">Main account: <b>{{ $mainLabel ?? 'not set' }}</b> (Integrations › Rent collection &amp; payouts). Anything you don't send elsewhere goes there.</p>
        <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-800">
            @forelse ($accounts as $a)
                @php $to = \App\Services\SettlementRoutes::destination($a); @endphp
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span><b>{{ $a->label }}</b> · {{ $to ? \App\Support\CompanyLedger::destinationLabel($to) : 'details missing' }}</span>
                    <span class="flex gap-2">
                        <button type="button" class="{{ $ghost }}" @click='edit = @json($a); type = edit.type'>Edit</button>
                        <form method="POST" action="{{ route('billing.settlement.account.delete', ['account' => $a->id] + $q) }}" onsubmit="return confirm('Remove {{ addslashes($a->label) }}? Its charges go to the main account.')">@csrf<button class="{{ $ghost }}">Remove</button></form>
                    </span>
                </li>
            @empty
                <li class="py-2 text-gray-500">No extra accounts yet: everything is settled to the main account.</li>
            @endforelse
        </ul>
        <form method="POST" action="{{ route('billing.settlement.account', $q) }}" x-show="edit" x-cloak class="grid gap-3 rounded-xl border border-gray-200 p-4 sm:grid-cols-3 dark:border-gray-800">
            @csrf
            <input type="hidden" name="id" :value="edit && edit.id">
            <div><label class="{{ $lbl }}">Name</label><input name="label" :value="edit && edit.label" placeholder="e.g. Garbage account" class="{{ $field }}" required></div>
            <div><label class="{{ $lbl }}">Pay to</label><select name="type" x-model="type" class="{{ $field }}">@foreach (\App\Services\SettlementRoutes::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
            <div x-show="type === 'mpesa'"><label class="{{ $lbl }}">M-Pesa number</label><input name="phone" :value="edit && edit.phone" placeholder="0712 345 678" class="{{ $field }}"></div>
            <div x-show="type === 'paybill'"><label class="{{ $lbl }}">Paybill number</label><input name="paybill" :value="edit && edit.paybill" inputmode="numeric" class="{{ $field }}"></div>
            <div x-show="type === 'paybill'"><label class="{{ $lbl }}">Account number</label><input name="account" :value="edit && edit.account" class="{{ $field }}"></div>
            <div x-show="type === 'till'"><label class="{{ $lbl }}">Till number</label><input name="till" :value="edit && edit.till" inputmode="numeric" class="{{ $field }}"></div>
            <div x-show="type === 'bank'"><label class="{{ $lbl }}">Bank</label><input name="bank" :value="edit && edit.bank" placeholder="e.g. Equity Bank" class="{{ $field }}"></div>
            <div x-show="type === 'bank'"><label class="{{ $lbl }}">Account number</label><input name="bank_account" :value="edit && edit.bank_account" class="{{ $field }}"></div>
            <div x-show="type === 'sharet'"><label class="{{ $lbl }}">Sharet business account ID</label><input name="sharet_account" :value="edit && edit.sharet_account" placeholder="SH-…" class="{{ $field }}"></div>
            <div class="flex items-end gap-2 sm:col-span-3"><button class="{{ $btn }}">Save account</button><button type="button" class="{{ $ghost }}" @click="edit = null">Cancel</button></div>
        </form>
    </section>

    {{-- 2. Per property: payment model and where each charge goes --}}
    <form method="POST" action="{{ route('billing.settlement.routes', $q) }}" class="space-y-4">
        @csrf
        <section class="{{ $card }} space-y-3">
            <h2 class="{{ $h }}">Every property</h2>
            <p class="text-sm text-gray-500">Where each charge goes unless a property says otherwise. How you pay scharge for every property: <b>{{ $companyPricing ? $models[$companyPricing] : 'billed by invoice (not on our rails yet)' }}</b>.</p>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($charges as $ck => $cl)
                    <div><label class="{{ $lbl }}">{{ $cl }}</label><select name="routes[all][{{ $ck }}]" class="{{ $field }}">{!! $accOptions($routes[''][$ck] ?? null) !!}</select></div>
                @endforeach
            </div>
        </section>
        @foreach ($properties as $p)
            <section class="{{ $card }} space-y-3" x-data="{ open: {{ isset($pricings[$p->id]) || ! empty($routes[$p->id]) ? 'true' : 'false' }} }">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="{{ $h }}">{{ $p->name }} <span class="text-xs font-normal text-gray-500">· {{ $p->units }} units</span></h2>
                    <button type="button" class="text-sm text-brand-500" @click="open = !open" x-text="open ? 'Hide' : 'Change for this property'"></button>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label class="{{ $lbl }}">How this property pays scharge</label>
                        <select name="pricing[{{ $p->id }}]" class="{{ $field }}">
                            <option value="">Same as every property{{ $companyPricing ? ' ('.$models[$companyPricing].')' : '' }}</option>
                            @foreach ($models as $mk => $ml)<option value="{{ $mk }}" @selected(($pricings[$p->id] ?? null) === $mk)>{{ $ml }}</option>@endforeach
                        </select></div>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" x-show="open" x-cloak>
                    @foreach ($charges as $ck => $cl)
                        <div><label class="{{ $lbl }}">{{ $cl }}</label><select name="routes[{{ $p->id }}][{{ $ck }}]" class="{{ $field }}"><option value="">As every property</option>{!! \Illuminate\Support\Str::after($accOptions($routes[$p->id][$ck] ?? null), '</option>') !!}</select></div>
                    @endforeach
                </div>
            </section>
        @endforeach
        <div class="flex flex-wrap items-center gap-3">
            <button class="{{ $btn }}">Save accounts &amp; properties</button>
            <span class="text-xs text-gray-500">Each account's payout carries its own small transaction charge. scharge's fees and any rent advance instalment come off the rent account first.</span>
        </div>
    </form>
</div>
@endsection
