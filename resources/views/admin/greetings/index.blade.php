{{-- Greetings calendar (Admin\GreetingController@index) --}}
@extends('layouts.app')
@section('title', 'Greetings')

@section('content')
@php
  $card = "rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]";
  $th = "p-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400";
  $td = "p-3 text-sm text-gray-800 dark:text-white/90";
  $link = "text-brand-600 hover:underline dark:text-brand-400";
  $local = fn ($t) => $t ? \Carbon\Carbon::parse($t, config("app.timezone"))->timezone(\App\Support\Occasion::TIMEZONE)->format("j M Y, H:i") : null;
@endphp
<div class="space-y-6">
  <div>
    <h1 class="text-2xl font-semibold text-gray-900 dark:text-white">Greetings</h1>
    <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-400">Holidays and company days we write to users about. Nothing goes out on its own: press Send on a day to pick when it goes out.</p>
  </div>
  @if (session('success'))<div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-500/30 dark:bg-green-500/10 dark:text-green-200">{{ session('success') }}</div>@endif

  @if (session('error'))<div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>@endif

  <div class="{{ $card }} overflow-x-auto"><h2 class="px-4 pt-4 text-base font-semibold text-gray-900 dark:text-white">Sent</h2>
    <table class="w-full"><thead><tr class="border-b border-gray-200 dark:border-gray-800"><th class="{{ $th }}">Greeting</th><th class="{{ $th }}">First sent</th><th class="{{ $th }} text-right">Sent</th><th class="{{ $th }} text-right">Viewed</th></tr></thead>
    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">@forelse ($sends as $s)<tr><td class="{{ $td }}"><a class="{{ $link }}" href="{{ route('admin.greetings.sends', $s->greeting) }}">{{ $s->greeting }}</a></td><td class="{{ $td }}">{{ $local($s->sent_at) }}</td><td class="{{ $td }} text-right">{{ number_format($s->sent) }}</td><td class="{{ $td }} text-right">{{ number_format($s->viewed) }} ({{ round(100 * $s->viewed / $s->sent) }}%)</td></tr>@empty<tr><td colspan="4" class="{{ $td }} text-gray-500">Nothing sent yet.</td></tr>@endforelse</tbody></table>
    <p class="p-4 text-xs text-gray-500 dark:text-gray-400">Views are approximate. Mail apps that block pictures hide a view, and some, like Apple Mail, load pictures by themselves. {{ number_format($optOuts) }} {{ $optOuts === 1 ? 'person has' : 'people have' }} unsubscribed.</p></div>

  <div class="{{ $card }} overflow-x-auto"><h2 class="px-4 pt-4 text-base font-semibold text-gray-900 dark:text-white">Calendar</h2>
    <table class="w-full"><thead><tr class="border-b border-gray-200 dark:border-gray-800"><th class="{{ $th }}">Next date</th><th class="{{ $th }}">Occasion</th><th class="{{ $th }}">Kind</th><th class="{{ $th }}">Subject</th><th class="{{ $th }}">Sending</th><th class="{{ $th }}"></th></tr></thead>
    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">@foreach ($occasions as $o)<tr>
      <td class="{{ $td }} whitespace-nowrap">{{ $o->next?->format('D j M Y') ?? ($o->audience === 'person' ? 'Each person\'s date' : 'Set the date') }}</td>
      <td class="{{ $td }}">{{ $o->name }}@unless ($o->enabled) <span class="text-xs text-gray-500">(off)</span>@endunless @if ($o->note)<span class="block text-xs text-gray-500 dark:text-gray-400">{{ $o->note }}</span>@endif</td>
      <td class="{{ $td }} whitespace-nowrap">{{ \App\Support\Occasion::KINDS[$o->kind] ?? $o->kind }}</td><td class="{{ $td }}">{{ $o->subject }}</td>
      @php($s = $schedules[\App\Support\Occasion::greeting($o)] ?? null)
      <td class="{{ $td }}">@if ($s?->status === 'scheduled')<span class="whitespace-nowrap font-medium">{{ $local($s->send_at) }}</span><span class="block text-xs text-gray-500 dark:text-gray-400">about {{ number_format($s->people) }} people</span>@elseif ($s?->status === 'sending')Going out now @elseif ($s?->status === 'sent')Sent for {{ substr($s->greeting, -4) }}@elseif ($s?->status === 'stopped')<span class="text-xs text-red-800 dark:text-red-300">{{ $s->result }}</span>@else<span class="text-gray-500 dark:text-gray-400">Not scheduled</span>@endif</td>
      <td class="{{ $td }} whitespace-nowrap text-right"><a class="{{ $link }}" target="_blank" href="{{ route('admin.greetings.preview', $o->key) }}">Preview</a> · <a class="{{ $link }}" href="{{ route('admin.greetings.edit', $o->key) }}">Edit</a>@if ($o->audience === 'everyone') · <a class="{{ $link }} font-medium" href="{{ route('admin.greetings.plan', $o->key) }}">Send</a>@endif</td></tr>@endforeach</tbody></table></div>
</div>
@endsection
