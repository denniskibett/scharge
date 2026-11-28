{{-- Dashboard: how the company pays (App\\Support\\Packages); the builder is on Billing. Admin and accountant only. --}}
@php
    $cid = (int) auth()->user()->company_id;
    $pk = \App\Support\Packages::forCompany($cid);
    $co = \App\Models\Company::find($cid);
    $month = $co?->price_per_unit !== null ? \App\Support\UnitPricing::month($cid, (float) $co->price_per_unit) : null;
    $units = \App\Support\UnitPricing::unitCounts($cid);
@endphp
<div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="min-w-0">
        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Your package</div>
        <div class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $pk['chosen'] ? \App\Support\Packages::label($pk) : 'Every module, on your area price' }}</div>
        <div class="text-sm text-gray-500 dark:text-gray-400">
            {{ number_format($units['in_use'] + $units['vacant']) }} units{{ $units['vacant'] ? ' ('.$units['vacant'].' vacant at half price)' : '' }}
            @if ($month) · <b class="text-gray-800 dark:text-white/90">KES {{ number_format($month['amount']) }}</b> a month @else · your account manager sets your price after setup @endif
        </div>
    </div>
    <a href="{{ route('billing.index') }}#package" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">{{ $pk['chosen'] ? 'Change package' : 'Choose a package' }}</a>
</div>
