@extends('home.layout')

@section('title', 'Houses to rent in Nairobi & Kenya, no agent fees | scharge listings')
@section('description', 'Vacant houses, apartments and short stays to rent in Nairobi and across Kenya. Rent, water, service charge and deposit shown up front. Book viewings free.')

@section('header_cta')
<a class="btn btn--primary" href="#owners">List my vacancy free</a>
@endsection

@section('subnav')
<nav class="subnav" aria-label="On this page"><div class="wrap"><a href="#browse">Browse</a><a href="#how">How renting works</a><a href="#owners">For owners</a></div></nav>
@endsection

@section('content')
@php
    // Real counts per type; the page opens on the type asked for (?type=stays), else on All (3): every listing, filtered the same way.
    $kindCount = [0, 0, 0];
    foreach ($listingItems ?? [] as $h) { $kindCount[$h['k']] = ($kindCount[$h['k']] ?? 0) + 1; }
    $startKind = ['stays' => 1, 'bnb' => 1, 'plots' => 2, 'rent' => 0, 'all' => 3][request('type')] ?? 3;
@endphp
<section class="hero" data-slider aria-roledescription="carousel" aria-label="Highlights">
<div class="hero-slide is-active" role="group" aria-roledescription="slide" aria-label="1 of 4">
<div class="hero-bg" style="background-image:url('{{ asset('assets/images/slides/listings-1.jpg') }}')"></div><div class="hero-shade"></div><div class="hero-stripe s-teal"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-teal">Vacant now · Ruaka · Inspected</span>
<h1 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">2 BR apartment, Mwangaza Court</h1>
<p>KES 38,000 a month. Water KES 150/m³, service charge KES 1,600, deposit one month. Borehole, backup power, lift.</p>
<div class="actions"><a class="btn btn--primary" href="#browse">Book a viewing</a><a class="btn btn--glass" href="#browse">Browse all vacancies</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="2 of 4">
<div class="hero-bg" data-bg="assets/images/slides/listings-2.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-jac"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-jac">Short stay · Diani</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">Diani Garden Cottage</h2>
<p>KES 12,000 a night. Two bedrooms, pool, five minutes to the beach. Free from 19 Oct.</p>
<div class="actions"><a class="btn btn--primary" href="#browse">Check dates</a><a class="btn btn--glass" href="#browse">Browse all vacancies</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="3 of 4">
<div class="hero-bg" data-bg="assets/images/slides/listings-3.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-gold"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-gold">Plots · Kitengela</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">50 × 100 plots, 12 of 40 left</h2>
<p>KES 950,000, paid over 12 months. Ready title, water on site, fenced.</p>
<div class="actions"><a class="btn btn--primary" href="#browse">Book a site visit</a><a class="btn btn--glass" href="#browse">Browse all vacancies</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="4 of 4">
<div class="hero-bg" data-bg="assets/images/slides/listings-4.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-red"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-red">Vacant now · Syokimau · Inspected</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">3 BR maisonette with garden</h2>
<p>KES 62,000 a month. DSQ, two parking bays, metered water, service charge KES 3,000.</p>
<div class="actions"><a class="btn btn--primary" href="#browse">Book a viewing</a><a class="btn btn--glass" href="#browse">Browse all vacancies</a></div>
</div>
</div>
<div class="hero-controls"><button class="hero-arrow hero-prev" aria-label="Previous slide">‹</button><button class="hero-dot" aria-label="Show slide 1" aria-current="true"></button><button class="hero-dot" aria-label="Show slide 2" aria-current="false"></button><button class="hero-dot" aria-label="Show slide 3" aria-current="false"></button><button class="hero-dot" aria-label="Show slide 4" aria-current="false"></button><button class="hero-arrow hero-next" aria-label="Next slide">›</button></div>
</section>
<section class="section" id="browse" data-kind="{{ $startKind }}" data-today="{{ now('Africa/Nairobi')->toDateString() }}"><div class="wrap stack-l">
<div class="filters"><div role="tablist" aria-label="Listing type" class="tabs"><button role="tab" class="tab" data-kind="3" aria-selected="false">All ({{ array_sum($kindCount) }})</button><button role="tab" class="tab" data-kind="0" aria-selected="false">Homes to rent ({{ $kindCount[0] }})</button><button role="tab" class="tab" data-kind="1" aria-selected="false">Short stays · BnB ({{ $kindCount[1] }})</button><button role="tab" class="tab" data-kind="2" aria-selected="false">Plots for sale ({{ $kindCount[2] }})</button></div>
<div class="filters-row"><div class="chip-row" style="align-items:center"><span class="small muted" style="font-weight:600">Area</span><span class="chip-row" id="area-chips"></span></div>
<label class="price" for="lmax" id="lmax-wrap"><span class="range-label"><span id="lmax-label">Max rent</span><b id="lmax-out" style="color:var(--ink)"></b></span><input id="lmax" type="range"></label>
<label class="check" style="gap:10px"><input id="lver" type="checkbox"> Inspected only</label></div></div>
<div class="row" style="justify-content:space-between;align-items:center"><span class="muted" id="result-line" aria-live="polite"></span><form class="row" style="gap:8px;align-items:center" method="POST" action="{{ route('site.listings.alert') }}" data-remote data-context="listing-search" novalidate>@csrf<label class="small" for="alert-ph">SMS me new matches</label><input id="alert-ph" name="phone" type="tel" required maxlength="40" placeholder="07XX XXX XXX" style="min-height:40px;padding:0 10px;border-radius:10px;border:1px solid var(--line);font:inherit;width:150px"><input type="hidden" name="search_kind"><input type="hidden" name="search_area"><input type="hidden" name="search_max"><input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true"><button class="btn btn--ink" type="submit" style="min-height:40px">Alert me</button></form></div>
<div class="listing-grid" id="listing-grid"></div>
<p id="none" class="card card--blush" hidden>Nothing matches yet. Widen the area or price, or leave your number for an SMS alert.</p>
<div class="modal-backdrop" id="detail-backdrop" hidden></div>
<div class="detail" id="detail" role="dialog" aria-modal="true" aria-labelledby="d-title" hidden><div class="stack"><div class="row" style="justify-content:space-between;align-items:flex-start;gap:10px"><div><h3 id="d-title"></h3><p class="muted" id="d-sub"></p></div><button type="button" class="t-btn" id="d-close" aria-label="Close">×</button></div><div id="d-lines"></div><div class="chip-row" id="d-tags"></div></div>
<div class="card card--blush"><form class="form" id="d-form" method="POST" action="{{ route('site.listings.request') }}" data-remote data-context="listing" novalidate>@csrf<div class="fields form"><h3 id="d-form-title"></h3><label for="v-name">Your name</label><input id="v-name" name="name" required maxlength="120" autocomplete="name"><label for="v-ph">Phone (WhatsApp)</label><input id="v-ph" name="phone" type="tel" required maxlength="40" autocomplete="tel"><label for="d-when" id="d-when-label"></label><input id="d-when" name="when" maxlength="120"><input type="hidden" name="listing_title"><input type="hidden" name="listing_area"><input type="hidden" name="listing_owner"><input type="hidden" name="listing_kind"><input type="hidden" name="listing_action"><input type="hidden" name="listing_slug"><input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true"><button class="btn btn--primary" type="submit" id="d-submit"></button><p class="small muted">Free. The owner or caretaker replies on WhatsApp.</p></div><div class="thanks stack" tabindex="-1"><h3>Request sent.</h3><p class="muted" id="d-thanks-msg"></p><button type="button" class="btn btn--ghost" data-reset>Send another request</button></div></form></div></div>
</div></section>
@if (! empty($listingItems))
<section class="section" id="all-vacancies" aria-labelledby="all-vacancies-h"><div class="wrap stack">
<h2 id="all-vacancies-h" style="font-size:1.3rem">Every listing, by type and area</h2>
@foreach ([0 => 'Homes to rent (by the month)', 1 => 'Short stays · BnB (by the night)', 2 => 'Plots for sale'] as $k => $heading)
@continue(! $kindCount[$k])
<h3 style="font-size:1.05rem;margin-top:8px">{{ $heading }}</h3>
@foreach (collect($listingItems)->where('k', $k)->groupBy('area')->sortKeys() as $area => $group)
<p class="small"><b>{{ $area }}:</b> @foreach ($group as $h)<a href="{{ $h['url'] }}">{{ $h['title'] }}, KES {{ number_format($h['price']) }}{{ $k === 1 ? ' a night' : ($k === 0 ? ' a month' : '') }}</a>@unless ($loop->last) · @endunless @endforeach</p>
@endforeach
@endforeach
</div></section>
@endif
<section class="section section--dark" id="how"><div class="wrap stack-l"><h2>Renting through scharge</h2><div class="grid"><div class="card card--dark"><span class="step-n" style="color:var(--rose)">01</span><h3>See the real cost</h3><p>Rent, water, service charge and deposit on every listing.</p></div><div class="card card--dark"><span class="step-n" style="color:var(--rose)">02</span><h3>Book a viewing free</h3><p>The caretaker confirms a time on WhatsApp.</p></div><div class="card card--dark"><span class="step-n" style="color:var(--rose)">03</span><h3>Apply in the app</h3><p>Upload your ID and payslip once; reuse for any listing.</p></div><div class="card card--dark"><span class="step-n" style="color:var(--rose)">04</span><h3>Pay safely, move in</h3><p>Deposit on M-Pesa to the property account, digital lease, keys.</p></div></div><p class="muted" style="color:var(--on-dark)">Never pay a deposit to a personal number. On scharge, deposits go to the property's account and you get a receipt.</p></div></section>
<section class="section" id="owners"><div class="wrap"><div class="section--red row" style="border-radius:28px;padding:clamp(24px,4vw,48px);align-items:center;justify-content:space-between"><div class="stack" style="max-width:40rem"><h2>Got an empty unit, listing or plot?</h2><p>List it here free with any scharge plan. Viewings, applications, screening and the first deposit all land in your dashboard, and you can show the same listings on your own website.</p></div><div class="actions"><a class="btn btn--light" href="{{ route('home') }}#pricing">List my vacancy</a><a class="btn btn--glass" href="{{ route('home.api') }}">Embed on my website</a></div></div></div></section>
@endsection

@push('page_data')
@verbatim
<script type="application/json" id="listings-data">{"items": @endverbatim@json($listingItems ?? [])@verbatim, "kinds": [{"name": "Homes to rent", "per": "/ month", "priceLabel": "Max rent", "min": 5000, "max": 150000, "step": 5000, "def": 150000, "btn": "Book a viewing", "formTitle": "Book a viewing", "whenLabel": "Preferred day", "whenHint": "e.g. Saturday morning", "formBtn": "Request viewing", "sentMsg": "The caretaker will WhatsApp you a time today."}, {"name": "Short stays", "per": "/ night", "priceLabel": "Max per night", "min": 2000, "max": 30000, "step": 500, "def": 30000, "btn": "Check dates", "formTitle": "Request these dates", "whenLabel": "Check-in and check-out", "whenHint": "e.g. 17\u201318 Oct", "formBtn": "Request booking", "sentMsg": "The host confirms on WhatsApp, then you pay a deposit on M-Pesa."}, {"name": "Plots for sale", "per": "total", "priceLabel": "Max price", "min": 300000, "max": 5000000, "step": 50000, "def": 5000000, "btn": "Book a site visit", "formTitle": "Book a site visit", "whenLabel": "Preferred day", "whenHint": "Site visits on Saturdays", "formBtn": "Request site visit", "sentMsg": "The landowner\u2019s team will call to arrange transport to the site."}, {"name": "Listings", "all": true}]}</script>
@endverbatim
@endpush

@push('jsonld')
@if (! empty($listingItems))
{!! \App\Support\Seo::script(\App\Support\Seo::listingList($listingItems)) !!}
@endif
@endpush
