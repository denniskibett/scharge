{{-- Who was sent a greeting and who viewed it (Admin\GreetingController@sends) --}}
@extends('layouts.app')
@section('title', $name)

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
    <a href="{{ route('admin.greetings.index') }}" class="text-sm {{ $link }}">Greetings</a>
    <h1 class="mt-1 text-2xl font-semibold text-gray-900 dark:text-white">{{ $name }} <span class="text-base font-normal text-gray-500">{{ $greeting }}</span></h1>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ number_format($viewed) }} of {{ number_format($sent) }} people have viewed it. Views are approximate.</p>
  </div>
  <p class="flex gap-4 text-sm">@foreach ([null => 'Everyone', 'viewed' => 'Viewed', 'not' => 'Not viewed'] as $k => $l)<a class="{{ (string) $show === (string) $k ? 'font-semibold text-gray-900 dark:text-white' : $link }}" href="{{ route('admin.greetings.sends', array_filter(['greeting' => $greeting, 'show' => $k])) }}">{{ $l }}</a>@endforeach</p>
  <div class="{{ $card }} overflow-x-auto">
    <table class="w-full"><thead><tr class="border-b border-gray-200 dark:border-gray-800"><th class="{{ $th }}">Person</th><th class="{{ $th }}">Sent</th><th class="{{ $th }}">First viewed</th><th class="{{ $th }}">Last viewed</th><th class="{{ $th }} text-right">Views</th></tr></thead>
    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">@forelse ($people as $p)<tr><td class="{{ $td }}">{{ $p->name ?? 'Deleted account' }}<span class="block text-xs text-gray-500">{{ $p->email }}</span></td><td class="{{ $td }}">{{ $local($p->created_at) }}</td><td class="{{ $td }}">{{ $local($p->first_viewed_at) ?? 'Not yet' }}</td><td class="{{ $td }}">{{ $local($p->last_viewed_at) }}</td><td class="{{ $td }} text-right">{{ number_format($p->views) }}</td></tr>@empty<tr><td colspan="5" class="{{ $td }} text-gray-500">Nobody here.</td></tr>@endforelse</tbody></table></div>
  {{ $people->links() }}
</div>
@endsection
