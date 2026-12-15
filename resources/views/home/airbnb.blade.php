@extends('home.layout')

@section('title', 'Airbnb host tools in Kenya | Calendar, smart locks, M-Pesa | scharge')
@section('description', 'What do platform commission, double bookings and guest calls cost you? Put a number on it in 2 minutes. For Airbnb and short-stay hosts in Kenya.')

@section('header_cta')
<a class="btn btn--primary" href="{{ route('host.register') }}">Add my listing</a>
@endsection

@section('subnav')
<nav class="subnav" aria-label="On this page"><div class="wrap"><a href="#problems">The problems</a><a href="#cost">What it costs you</a><a href="#calc">Pricing</a><a href="#sync">Calendar sync</a><a href="#faq">FAQ</a></div></nav>
@endsection

@section('content')
@php
$faqs = [
    ['Do you take a percentage of my bookings?', 'No. You pay a flat monthly fee per listing based on the area. Your bookings are yours.'],
    ['Do you replace a co-host?', 'We replace the systems: codes, messages, checklists and reports. Someone still needs to clean and handle emergencies, usually your caretaker or cleaner, who use scharge free.'],
    ['Which smart locks work?', 'Wi-Fi smart locks that run on TTLock, igloohome or Yale apps, the brands most sold in Kenya. No smart lock yet? Use the key-handover checklist and we’ll suggest one.'],
    ['Will it connect to my Airbnb account?', 'Calendar sync with Airbnb and Booking.com is coming soon. Join the waitlist and we’ll set it up for you first.'],
    ['I also have long-term tenants. One account?', 'Yes. Short stays and long lets on one dashboard, each priced by its own type and area.'],
    ['Is guest data safe?', 'Yes. We follow Kenya’s Data Protection Act, 2019, and the data law of each country we launch in. Guest IDs are encrypted, shown only to you and your team, and deleted 90 days after checkout unless there is an open damage claim.'],
];
@endphp
{{-- Problem first (owner, 15 Dec 2026): hosts see what commission, double bookings and turnovers cost them before anything about scharge. --}}
<section class="hero" data-slider aria-roledescription="carousel" aria-label="Highlights">
<div class="hero-slide is-active" role="group" aria-roledescription="slide" aria-label="1 of 4">
<div class="hero-bg" style="background-image:url('{{ asset('assets/images/slides/airbnb-1.jpg') }}')"></div><div class="hero-shade"></div><div class="hero-stripe s-jac"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-jac">For Airbnb hosts</span>
<h1 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How much did you pay the platforms in commission this year?</h1>
<p>Repeat guests and locals still book through Airbnb and Booking.com, and every booking pays their cut.</p>
<div class="actions"><a class="btn btn--primary" href="#cost">What is this costing you?</a><a class="btn btn--glass" href="#problems">See the usual problems</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="2 of 4">
<div class="hero-bg" data-bg="assets/images/slides/airbnb-2.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-teal"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-teal">Calendars</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">When did you last sell the same night twice?</h2>
<p>Calendars updated by hand, one missed sync, and two guests at the door with a bad review to follow.</p>
<div class="actions"><a class="btn btn--primary" href="#cost">What is this costing you?</a><a class="btn btn--glass" href="#sync">See what happens</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="3 of 4">
<div class="hero-bg" data-bg="assets/images/slides/airbnb-3.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-gold"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-gold">Guest calls</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How many calls did your guests make this week?</h2>
<p>Lock codes, Wi-Fi, directions and the guard at the gate, every stay, by phone, often at midnight.</p>
<div class="actions"><a class="btn btn--primary" href="#cost">What is this costing you?</a><a class="btn btn--glass" href="#problems">See the usual problems</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="4 of 4">
<div class="hero-bg" data-bg="assets/images/slides/airbnb-4.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-red"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-red">Turnovers</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">Was your last clean done properly?</h2>
<p>Most hosts find out from the next guest's review, and a damage claim without photos goes nowhere.</p>
<div class="actions"><a class="btn btn--primary" href="#cost">What is this costing you?</a><a class="btn btn--glass" href="#problems">See the usual problems</a></div>
</div>
</div>
<div class="hero-controls"><button class="hero-arrow hero-prev" aria-label="Previous slide">‹</button><button class="hero-dot" aria-label="Show slide 1" aria-current="true"></button><button class="hero-dot" aria-label="Show slide 2" aria-current="false"></button><button class="hero-dot" aria-label="Show slide 3" aria-current="false"></button><button class="hero-dot" aria-label="Show slide 4" aria-current="false"></button><button class="hero-arrow hero-next" aria-label="Next slide">›</button></div>
</section>
<section class="section" id="problems"><div class="wrap stack-l">
<div class="stack" style="max-width:48rem"><span class="label">The problems nobody adds up</span><h2>What does a booking really earn you?</h2><p class="lead">After commission, cleaning, power and the calls, many hosts earn far less per night than they think.</p></div>
<div class="grid">
@foreach ([
    ['Commission on every booking', 'Repeat guests and locals still book through the platforms and pay their cut.'],
    ['Double bookings', 'One missed calendar update and two guests arrive for the same night.'],
    ['Guests calling for codes, Wi-Fi and directions', 'Every stay, the same calls, often late at night.'],
    ['Turnovers you cannot check', 'You hear about a bad clean from the next guest.'],
    ['Damage with no proof', 'Without photos, a damage claim is your word against theirs.'],
    ['Not knowing what each listing really earns', 'Power, cleaning and fees come out of a payout you never see itemised.'],
] as [$h, $p])<div class="card"><h3>{{ $h }}</h3><p>{{ $p }}</p></div>@endforeach
</div>
</div></section>
@include('home.partials.cost-calculator', ['costGroup' => 'shortstay', 'costGroups' => ['shortstay']])
<section class="section" id="calc"><div class="wrap stack-l">
<div class="stack"><h2>A flat fee per listing. Never a cut of your bookings.</h2><p class="lead">Your price depends on the area. Your bookings stay yours.</p></div>
<div class="row" style="align-items:flex-start" id="host-calc">
<div class="calc" style="flex:1 1 420px;border:1px solid var(--line)"><b>Area</b><div class="band-grid"><button type="button" class="band" data-hband="0" aria-pressed="false"><b>Prime · KES 1,500</b><small>e.g. Westlands, Kilimani, Karen</small></button><button type="button" class="band" data-hband="1" aria-pressed="false"><b>Upmarket · KES 1,000</b><small>e.g. Kileleshwa, Lavington, Nyali</small></button><button type="button" class="band" data-hband="2" aria-pressed="false"><b>Mid-market · KES 700</b><small>e.g. Ruaka, Kasarani, Thika Rd</small></button><button type="button" class="band" data-hband="3" aria-pressed="false"><b>Affordable · KES 400</b><small>e.g. Kitengela, Ruiru, Rongai</small></button></div>
<label class="range-label" for="h-listings"><span>Listings</span><b id="h-listings-out">2</b></label><input id="h-listings" type="range" min="1" max="30" value="2">
<label class="range-label" for="h-nightly"><span>Average nightly rate</span><b id="h-nightly-out">KES 7,500</b></label><input id="h-nightly" type="range" min="2000" max="30000" step="500" value="7500">
<label class="range-label" for="h-occ"><span>Nights booked</span><b id="h-occ-out">65%</b></label><input id="h-occ" type="range" min="20" max="95" step="5" value="65"></div>
<div class="stack" style="flex:1 1 380px"><div class="result" aria-live="polite"><span class="small muted" id="h-summary"></span><span class="amount" id="h-cost"></span><span class="small muted">per month</span><span class="small muted" id="h-share"></span>
<div class="kv" style="border-color:#3a2a2d"><span class="muted">A co-host at 20% would cost</span><b id="h-cohost"></b></div><div class="kv" style="border:0"><span class="muted">Pay yearly (12 months for 10)</span><b id="h-yearly"></b></div>
<a class="btn btn--primary" href="{{ route('home.listings') }}#owners" style="align-self:flex-start">Add my first listing</a></div>
<div class="card"><p><b style="color:var(--ink)">30+ listings or a serviced-apartment block?</b> Talk to us for a tailored quote. <a href="{{ route('home.developers') }}#talk">Talk to sales</a></p></div></div>
</div></div></section>
<section class="section section--blush" id="sync"><div class="wrap stack-l">
<div class="stack"><span class="label">Calendar sync and listings</span><h2>Every listing, one calendar. No double bookings.</h2><p class="lead">Connect Airbnb, Booking.com and your direct bookings. When a night is booked on one, it closes on the others.</p></div>
<div class="sync" id="sync-demo"><div class="row" style="justify-content:space-between;align-items:center"><b>Kilimani Loft, 12 to 25 Oct</b><div class="toggle-group" role="group" aria-label="Sync"><button type="button" data-sync="on" aria-pressed="true">With scharge sync</button><button type="button" data-sync="off" aria-pressed="false">Without sync</button></div></div>
<div class="table-wrap" style="border:0"><div class="sync-grid"></div></div><div class="sync-note" aria-live="polite"></div></div>
<div class="row"><div class="calc" style="flex:1 1 420px"><b>Manage all your listings in one place</b><div class="kv" style="flex-wrap:wrap;align-items:center"><span style="display:flex;flex-direction:column;flex:1 1 180px"><b>Kilimani Loft</b><span class="small muted">1 BR, 2 guests, smart lock</span></span><b>KES 7,400 <span class="small muted">/ night</span></b><span class="chip-row"><span class=pill style=background:var(--blush);color:var(--red-deep)>Airbnb</span><span class=pill style=background:var(--blush);color:var(--red-deep)>Booking</span><span class=pill style=background:var(--blush);color:var(--red-deep)>Direct</span></span><span class="small" style="color:var(--red);font-weight:600">81% booked</span></div><div class="kv" style="flex-wrap:wrap;align-items:center"><span style="display:flex;flex-direction:column;flex:1 1 180px"><b>Westlands Studio</b><span class="small muted">Studio, 2 guests</span></span><b>KES 5,200 <span class="small muted">/ night</span></b><span class="chip-row"><span class=pill style=background:var(--blush);color:var(--red-deep)>Airbnb</span><span class=pill style=background:var(--blush);color:var(--red-deep)>Direct</span></span><span class="small" style="color:var(--red);font-weight:600">74% booked</span></div><div class="kv" style="flex-wrap:wrap;align-items:center"><span style="display:flex;flex-direction:column;flex:1 1 180px"><b>Diani Garden Cottage</b><span class="small muted">2 BR, 4 guests, pool</span></span><b>KES 12,000 <span class="small muted">/ night</span></b><span class="chip-row"><span class=pill style=background:var(--blush);color:var(--red-deep)>Airbnb</span><span class=pill style=background:var(--blush);color:var(--red-deep)>Booking</span></span><span class="small" style="color:var(--red);font-weight:600">62% booked</span></div><p class="small muted">Change prices, minimum nights and blocked dates once; scharge updates every connected channel.</p></div>
<div class="calc section--dark" style="flex:1 1 420px"><b>How every stay runs</b><div style="display:flex;gap:12px"><span class="t-logo" style="width:30px;height:30px;border-radius:50%;background:var(--red);color:#fff;font-size:12px">1</span><span><b>Guest books</b><br><span class="small" style="color:var(--on-dark)">On Airbnb, Booking.com or your direct link. Other channels close.</span></span></div><div style="display:flex;gap:12px"><span class="t-logo" style="width:30px;height:30px;border-radius:50%;background:var(--red);color:#fff;font-size:12px">2</span><span><b>ID and deposit</b><br><span class="small" style="color:var(--on-dark)">Guest ID checked; damage deposit held on direct bookings.</span></span></div><div style="display:flex;gap:12px"><span class="t-logo" style="width:30px;height:30px;border-radius:50%;background:var(--red);color:#fff;font-size:12px">3</span><span><b>Codes sent</b><br><span class="small" style="color:var(--on-dark)">Smart-lock code, gate pass for the guard, Wi-Fi and directions.</span></span></div><div style="display:flex;gap:12px"><span class="t-logo" style="width:30px;height:30px;border-radius:50%;background:var(--red);color:#fff;font-size:12px">4</span><span><b>Stay</b><br><span class="small" style="color:var(--on-dark)">Guest messages and issues land in one inbox.</span></span></div><div style="display:flex;gap:12px"><span class="t-logo" style="width:30px;height:30px;border-radius:50%;background:var(--red);color:#fff;font-size:12px">5</span><span><b>Turnover</b><br><span class="small" style="color:var(--on-dark)">Cleaner checklist with photos; damage claims if needed.</span></span></div><div style="display:flex;gap:12px"><span class="t-logo" style="width:30px;height:30px;border-radius:50%;background:var(--red);color:#fff;font-size:12px">6</span><span><b>Payout report</b><br><span class="small" style="color:var(--on-dark)">Earnings per listing and channel, net of cleaning and fees.</span></span></div><a class="btn btn--primary" href="#calc" style="align-self:flex-start">Work out my cost</a></div></div>
</div></section>
<section class="section"><div class="wrap"><div class="section--dark row" style="border-radius:28px;padding:clamp(24px,4vw,44px);align-items:center">
<div class="stack" style="flex:1 1 360px"><span class="label">Direct bookings</span><h2>Take bookings on your own website, with no platform commission.</h2><p class="lead">Embed a booking calendar that shows your real availability across Airbnb and Booking.com, takes an M-Pesa deposit and closes the dates everywhere.</p></div>
<div class="actions" style="flex:1 1 280px"><a class="btn btn--primary" href="{{ route('home.api') }}#code">See the booking widget</a><a class="btn btn--glass" href="{{ route('home.listings') }}">Your listings on open listings</a></div></div></div></section>
<section class="section" id="how"><div class="wrap stack-l"><h2>How a stay runs on scharge.</h2><div class="steps"><div class="step"><span class="label">Booked</span><h3>Guest books</h3><p class="muted">On Airbnb, Booking.com or directly on M-Pesa.</p></div><div class="step"><span class="label">Day before</span><h3>ID &amp; deposit</h3><p class="muted">Guest uploads ID; deposit held.</p></div><div class="step"><span class="label">Morning of</span><h3>Codes sent</h3><p class="muted">Lock code, Wi-Fi, directions; guard gets the gate pass.</p></div><div class="step"><span class="label">During</span><h3>Stay</h3><p class="muted">Guest messages and issues in one thread.</p></div><div class="step"><span class="label">Checkout</span><h3>Turnover</h3><p class="muted">Cleaner runs the photo checklist; code expires.</p></div><div class="step"><span class="label">Month end</span><h3>Payout report</h3><p class="muted">Net earnings per listing and channel.</p></div></div></div></section>
<section class="section section--blush" id="faq"><div class="wrap stack-l" style="max-width:860px"><h2>Host questions</h2><div class="faq stack">@foreach ($faqs as [$q, $a])<details><summary>{{ $q }}</summary><p>{!! $a !!}</p></details>@endforeach</div></div></section>
<section class="section"><div class="wrap stack-l">
<h2>Your money, your data, our promise.</h2>
<div class="grid">
<div class="card"><h3>Where your money sits</h3><p>Tenants and guests pay by M-Pesa, card or bank through Sharet Pay, and every payment is matched to the right unit. Your rent is settled to your own Paybill, bank or M-Pesa number every 2 hours, Monday to Friday 08:00 to 16:00 and Saturday 08:00 to 12:00, or straight away when you press Settle now. Every shilling is on your statement.</p></div>
<div class="card"><h3>How we protect data</h3><p>We handle tenant and guest data under Kenya’s Data Protection Act, 2019, and the data protection law of every country we launch in. IDs are encrypted, visible only to people you choose, and deleted when you ask.</p></div>
<div class="card section--red" style="border:0"><h3>Free move-in</h3><p style="color:#fff">We import your units, listings and history for free, and your first collection unlocks 2 extra months.</p></div>
</div></div></section>
<section class="section section--red"><div class="wrap row" style="align-items:center;justify-content:space-between"><div class="stack"><h2>Worth stopping? We will show you how.</h2><p>Put a number on it first. Free for your cleaner and caretaker.</p></div><a class="btn btn--light" href="#cost">What is this costing you?</a></div></section>
@endsection

@push('page_data')
@verbatim
<script type="application/json" id="host-data">{"bands": [{"name": "Prime", "eg": "e.g. Westlands, Kilimani, Karen", "rate": 1500}, {"name": "Upmarket", "eg": "e.g. Kileleshwa, Lavington, Nyali", "rate": 1000}, {"name": "Mid-market", "eg": "e.g. Ruaka, Kasarani, Thika Rd", "rate": 700}, {"name": "Affordable", "eg": "e.g. Kitengela, Ruiru, Rongai", "rate": 400}]}</script>
@endverbatim
@endpush

@push('jsonld')
{!! \App\Support\Seo::script(\App\Support\Seo::faq($faqs)) !!}
@endpush
