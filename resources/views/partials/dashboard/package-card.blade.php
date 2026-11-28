{{-- Dashboard: how the company pays (App\Support\Packages), the most it would pay with every house let, and what it pays now with vacant houses at the vacant rate. Admin and accountant only. --}}
@php
    $cid = (int) auth()->user()->company_id;
    $pk = \App\Support\Packages::forCompany($cid);
    $co = \App\Models\Company::find($cid);
    $units = \App\Support\UnitPricing::unitCounts($cid);
    $agreed = in_array($co?->crm_profile['negotiated']['status'] ?? null, ['agreed', 'approved'], true) ? (float) $co->crm_profile['negotiated']['price'] : null;
    $price = $co?->price_per_unit !== null ? (float) $co->price_per_unit : $agreed;
    $now = $price !== null ? \App\Support\UnitPricing::month($cid, $price) : null;
    $max = $price !== null ? \App\Support\UnitPricing::month($cid, $price, null, true) : null;
    $total = $units['in_use'] + $units['vacant'];
@endphp
<div class="mb-6 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Your package</div>
            <div class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $pk['chosen'] ? \App\Support\Packages::label($pk) : 'Every module, on your area price' }}</div>
            <div class="text-sm text-gray-500 dark:text-gray-400">{{ number_format($total) }} {{ $total === 1 ? 'house' : 'houses' }}: {{ number_format($units['in_use']) }} let, {{ number_format($units['vacant']) }} vacant</div>
        </div>
        <a href="{{ route('billing.index') }}#package" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">{{ $pk['chosen'] ? 'Change package' : 'Choose a package' }}</a>
    </div>
    @if ($now && $max)
        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="rounded-xl bg-gray-50 p-3 dark:bg-white/5">
                <div class="text-xs text-gray-500 dark:text-gray-400">You pay now</div>
                <div class="text-xl font-semibold text-gray-800 dark:text-white/90">KES {{ number_format($now['amount']) }}</div>
                <div class="text-xs text-gray-500">a month{{ $units['vacant'] ? ', vacant houses at half price' : '' }}</div>
            </div>
            <div class="rounded-xl bg-gray-50 p-3 dark:bg-white/5">
                <div class="text-xs text-gray-500 dark:text-gray-400">The most you would pay</div>
                <div class="text-xl font-semibold text-gray-800 dark:text-white/90">KES {{ number_format($max['amount']) }}</div>
                <div class="text-xs text-gray-500">a month, with every house let</div>
            </div>
            <div class="rounded-xl bg-emerald-50 p-3 dark:bg-emerald-500/10">
                <div class="text-xs text-emerald-700 dark:text-emerald-400">Saved while houses are empty</div>
                <div class="text-xl font-semibold text-emerald-700 dark:text-emerald-300">KES {{ number_format(max(0, $max['amount'] - $now['amount'])) }}</div>
                <div class="text-xs text-emerald-700/80 dark:text-emerald-400/80">{{ $units['vacant'] ? 'Fill them and your rent grows far more than your fee.' : 'Every house is let.' }}</div>
            </div>
        </div>
    @else
        <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">Your account manager confirms your price after setup. The package builder on Billing shows your fee now and with every house let.</p>
    @endif
</div>
