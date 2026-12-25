{{-- One occasion: its wording and date (Admin\GreetingController@edit) --}}
@extends('layouts.app')
@section('title', $o->name)

@section('content')
@php($field = 'mt-1 w-full rounded-lg border border-gray-300 bg-transparent px-3 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90')
<form method="POST" action="{{ route('admin.greetings.update', $o->key) }}" class="max-w-2xl space-y-5">
  @csrf @method('PUT')
  <div>
    <a href="{{ route('admin.greetings.index') }}" class="text-sm text-brand-600 hover:underline dark:text-brand-400">Greetings</a>
    <h1 class="mt-1 text-2xl font-semibold text-gray-900 dark:text-white">{{ $o->name }}</h1>
    @if ($o->note)<p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $o->note }}</p>@endif
  </div>
  @if ($errors->any())<div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>@endif
  @if ($o->rule === 'set')<label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Date (set it again each year)<input type="date" name="date_on" value="{{ old('date_on', $o->date_on ? substr($o->date_on, 0, 10) : '') }}" class="{{ $field }}"></label>@endif
  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Subject<input name="subject" maxlength="150" required value="{{ old('subject', $o->subject) }}" class="{{ $field }}"></label>
  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Heading<input name="heading" maxlength="150" required value="{{ old('heading', $o->heading) }}" class="{{ $field }}"></label>
  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">First paragraph<textarea name="body_1" rows="3" required class="{{ $field }}">{{ old('body_1', $o->body_1) }}</textarea></label>
  <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Second paragraph<textarea name="body_2" rows="4" required class="{{ $field }}">{{ old('body_2', $o->body_2) }}</textarea></label>
  <p class="text-xs text-gray-500 dark:text-gray-400">Words in double brackets, like @{{first_name}}, @{{thanks}} and @{{year}}, are filled in for each person when it is sent.</p>
  <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300"><input type="checkbox" name="enabled" value="1" @checked($o->enabled)> Allow this one to be sent</label>
  <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Save</button>
</form>
@endsection
