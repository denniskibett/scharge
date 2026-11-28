@extends('layouts.app')

@section('content')
@php $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]'; @endphp
<div>
    @include('crm.partials.nav', ['title' => 'Removed', 'subtitle' => 'Companies taken out of the CRM. They keep their history and are never emailed or re-imported. If one gets in touch again (replies, books a demo, sends a form or signs up) it comes back by itself; you can also restore it here.'])
    <div class="{{ $card }} overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-gray-100 text-xs uppercase text-gray-500 dark:border-gray-800"><tr><th class="px-4 py-3">Company</th><th class="px-4 py-3">Removed</th><th class="px-4 py-3">Why</th><th class="px-4 py-3">Account manager</th><th class="px-4 py-3"></th></tr></thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
            @forelse ($companies as $c)
                <tr>
                    <td class="px-4 py-3 font-medium text-gray-800 dark:text-white/90"><a href="{{ route('crm.companies.show', $c) }}" class="hover:text-brand-500">{{ $c->name }}</a>@if ($c->profile('reached_out'))<span class="ml-2 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600 dark:bg-white/10 dark:text-gray-300">reached out</span>@endif</td>
                    <td class="whitespace-nowrap px-4 py-3 text-gray-600 dark:text-gray-300">{{ $c->deleted_at?->timezone('Africa/Nairobi')->format('j M Y') }}</td>
                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ \Illuminate\Support\Str::limit((string) $c->profile('removed.reason'), 140) }}</td>
                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $c->owner?->name ?? '—' }}</td>
                    <td class="px-4 py-3 text-right"><form method="POST" action="{{ route('crm.companies.restore', $c) }}" onsubmit="return confirm('Bring {{ addslashes($c->name) }} back into the CRM?')">@csrf<button class="font-medium text-brand-500">Restore</button></form></td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-6 text-center text-gray-500">Nothing removed.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $companies->links() }}</div>
</div>
@endsection
