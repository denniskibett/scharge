{{-- Pick when a greeting goes out (Admin\GreetingController@plan) --}}
@extends('layouts.app')
@section('title', 'Send '.$o->name)

@section('content')
@php
  $field = 'mt-1 w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
  $label = 'block text-sm font-medium text-gray-700 dark:text-gray-300';
  $at = $schedule?->status === 'scheduled' ? \Carbon\Carbon::parse($schedule->send_at, config('app.timezone'))->timezone(\App\Support\Occasion::TIMEZONE) : null;
  $closed = in_array($schedule?->status, ['sending', 'sent'], true);
  $default = $day && $day->gte(\App\Support\Occasion::today()) ? $day->toDateString() : '';
@endphp
<div class="space-y-6">
  <div>
    <a href="{{ route('admin.greetings.index') }}" class="text-sm text-brand-600 hover:underline dark:text-brand-400">Greetings</a>
    <h1 class="mt-1 text-2xl font-semibold text-gray-900 dark:text-white">Send {{ $o->name }}</h1>
    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $day ? $day->format('l j F Y') : 'No date set yet' }} · {{ number_format($people) }} {{ $people === 1 ? 'person' : 'people' }} to email @if ($already)· {{ number_format($already) }} already sent @endif</p>
  </div>
  @if (session('success'))<div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-500/30 dark:bg-green-500/10 dark:text-green-200">{{ session('success') }}</div>@endif
  @if (session('error') || $errors->any())<div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') ?: $errors->first() }}</div>@endif

  <div class="grid gap-6 lg:grid-cols-2">
    <div class="space-y-5">
      @if ($closed)
        <p class="text-sm text-gray-700 dark:text-gray-300">{{ $schedule->status === 'sent' ? 'This greeting has gone out. '.$schedule->result : 'This greeting is going out now.' }}</p>
      @else
      @if ($at)<p class="rounded-xl border border-gray-200 px-4 py-3 text-sm text-gray-800 dark:border-gray-800 dark:text-white/90">Set to go out on <strong>{{ $at->format('l j F Y') }} at {{ $at->format('H:i') }}</strong>.</p>@endif
      <form method="POST" action="{{ route('admin.greetings.schedule', $o->key) }}" class="space-y-5">
        @csrf
        @foreach ($blanks as $b)<label class="{{ $label }}">{{ ucfirst(str_replace('_', ' ', $b)) }}<input name="fill[{{ $b }}]" maxlength="60" required value="{{ old("fill.$b", $fills[$b] ?? '') }}" placeholder="4 January" class="{{ $field }}"></label>@endforeach
        <div class="grid grid-cols-2 gap-4">
          <label class="{{ $label }}">Date<input type="date" name="date" required value="{{ old('date', $at?->toDateString() ?? $default) }}" class="{{ $field }}"></label>
          <label class="{{ $label }}">Time (Nairobi)<input type="time" name="time" required value="{{ old('time', $at?->format('H:i') ?? '08:00') }}" class="{{ $field }}"></label>
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300"><input type="checkbox" name="agree" value="1" required> I have checked the email. Send it to everyone at this time.</label>
        <div class="flex flex-wrap gap-3">
          <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">{{ $at ? 'Change the time' : 'Schedule it' }}</button>
          <button formaction="{{ route('admin.greetings.sample', $o->key) }}" onclick="this.form.noValidate = true" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Send me a sample</button>
        </div>
      </form>
      @if ($at)<form method="POST" action="{{ route('admin.greetings.cancel', $o->key) }}">@csrf @method('DELETE')<button class="text-sm text-red-800 hover:underline dark:text-red-300">Don't send it</button></form>@endif
      <p class="text-xs text-gray-500 dark:text-gray-400">People who unsubscribed and addresses that do not exist are left out. If the list grows a lot before then, it stops and tells you here.</p>
      @endif
    </div>
    <iframe title="The email" src="{{ route('admin.greetings.preview', $o->key) }}" class="w-full rounded-xl border border-gray-200 bg-white dark:border-gray-800" style="height:640px"></iframe>
  </div>
</div>
@endsection
