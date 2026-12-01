{{-- Tentative account (Support\TentativeAccount): buildings mapped to this company, prepared as its properties so onboarding leaves only the units. --}}
@php $prep = collect((array) $company->profile('prospect_properties', []))->filter(fn ($p) => ! empty($p['tentative'])); @endphp
@if ($prep->isNotEmpty() && ! $company->profile('setup.started_at'))
<section class="{{ $card }} space-y-3" aria-labelledby="tent-h">
    <h2 id="tent-h" class="{{ $h }}">Account ready to set up: {{ $prep->count() }} propert{{ $prep->count() === 1 ? 'y' : 'ies' }} prepared</h2>
    <p class="text-sm text-gray-600 dark:text-gray-300">Mapped from {{ $company->profile('tentative_account.source', 'the map') }}. Nothing is created yet. When they say yes, <b>Set up their account</b> creates these properties (matched to existing ones, so each building exists once), and they only add their units.</p>
    <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-800">
        @foreach ($prep->take(12) as $p)
            <li class="flex justify-between gap-2 py-1.5"><span>{{ $p['name'] }}</span><span class="text-xs text-gray-500">{{ $p['location'] ?? '' }}</span></li>
        @endforeach
        @if ($prep->count() > 12)<li class="py-1.5 text-xs text-gray-500">and {{ $prep->count() - 12 }} more</li>@endif
    </ul>
</section>
@endif
