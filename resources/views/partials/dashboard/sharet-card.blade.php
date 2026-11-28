{{-- Dashboard: the client's Sharet Pay business account (SharetBusiness), for sending money abroad. Admin and accountant. --}}
@php $sb = \App\Services\Sharet\SharetBusiness::status((int) auth()->user()->company_id); @endphp
@if (\App\Services\Integrations::sharet())
<div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="min-w-0">
        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Sharet Pay business account</div>
        @if ($sb['connected'])
            <div class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">Set up · {{ $sb['sharet_id'] }}</div>
            <div class="text-sm text-gray-500 dark:text-gray-400">Send money abroad in USD, KES and other currencies, and pay other Sharet accounts free. Your rent still settles to your own account.</div>
        @else
            <div class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $sb['pending'] ? 'Finish setting it up' : 'Set it up in 2 minutes' }}</div>
            <div class="text-sm text-gray-500 dark:text-gray-400">For sending money abroad (owners, family, suppliers) in USD, KES and other currencies. It does not change where your rent goes.</div>
        @endif
    </div>
    @if ($sb['connected'])
        <a href="{{ \App\Services\Sharet\SharetBusiness::OPEN_URL }}" target="_blank" rel="noopener" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300">Send money abroad</a>
    @else
        <form method="POST" action="{{ route('sharet.business') }}">@csrf<button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Set up Sharet Pay</button></form>
    @endif
</div>
@endif
