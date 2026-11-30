{{-- How a client on scharge's rails pays (App\Services\Settlement::pricing): no separate bill; fees come off settlements. --}}
@php
    $cid = (int) \App\Support\Modules::companyOf(auth()->user());
    $mode = \App\Services\Settlement::pricing($cid);
    $pct = rtrim(rtrim(number_format(\App\Services\Settlement::processingPercent(), 2), '0'), '.');
    $markup = rtrim(rtrim(number_format((float) config('settlement.charges.markup_percent'), 1), '0'), '.');
@endphp
<div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]">
  <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">How you pay scharge</h3>
  @if ($mode === 'subscription')
    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">There is no bill to pay. When a house pays, <b>KES {{ number_format(\App\Services\Settlement::unitRate($cid)) }}</b> (your monthly fee per house) comes off that settlement, once a month and only for houses that paid. Each settlement also carries the transaction charge to send it (Sharet Pay's cost plus {{ $markup }}%). Expense management and payroll are included.</p>
  @else
    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">You chose <b>rent collection</b>: there is no monthly subscription. You pay a <b>{{ $pct }}% processing fee</b>{{ config('settlement.processing.add_transaction_charge') ? ' plus the transaction charge to send each settlement (Sharet Pay\'s cost plus '.$markup.'%)' : '' }} on what is collected through you (rent, water, service charge and other bills), taken at each settlement. Expense management, suppliers and payroll are included.</p>
  @endif
  <p class="mt-2 text-xs text-gray-500">Every line is on your statement. @if (\App\Services\SettlementRoutes::installed())<a href="{{ route('billing.settlement') }}" class="font-medium text-brand-500">Accounts &amp; properties</a>: send rent, garbage, water… to different accounts and choose per property how you pay.@endif</p>
</div>
