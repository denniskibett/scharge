@extends('home.layout')

@section('title', 'Software for real estate developers in Kenya | Instalments & handover | scharge')
@section('description', 'What does uncollected service charge, late plot instalments and hand-built bank reports cost you? Put a number on it in 2 minutes. For developers and landowners in Kenya.')

@section('header_cta')
<a class="btn btn--primary" href="#cost">Get started</a>
@endsection

@section('subnav')
<nav class="subnav" aria-label="On this page"><div class="wrap"><a href="#dev">Developers</a><a href="#land">Landowners</a><a href="#cost">What it costs you</a><a href="#how">Where it goes wrong</a></div></nav>
@endsection

@section('content')
{{-- Problem first (owner, 15 Dec 2026): developers and landowners see their problems and what they cost before anything about scharge. --}}
<section class="hero" data-slider aria-roledescription="carousel" aria-label="Highlights">
<div class="hero-slide is-active" role="group" aria-roledescription="slide" aria-label="1 of 4">
<div class="hero-bg" style="background-image:url('{{ asset('assets/images/slides/developers-1.jpg') }}')"></div><div class="hero-shade"></div><div class="hero-stripe s-teal"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-teal">For property developers</span>
<h1 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How much service charge went uncollected after your last handover?</h1>
<p>Residents who never start paying, a management company still chasing, and buyers asking who runs the building.</p>
<div class="actions"><a class="btn btn--primary" href="#cost">What is this costing you?</a><a class="btn btn--glass" href="#dev">See the usual problems</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="2 of 4">
<div class="hero-bg" data-bg="assets/images/slides/developers-2.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-gold"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-gold">For landowners</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How many plot buyers are behind on their instalments?</h2>
<p>Balances in a book, M-Pesa messages to match by hand, and buyers who say they have already paid.</p>
<div class="actions"><a class="btn btn--primary" href="#cost">What is this costing you?</a><a class="btn btn--glass" href="#land">See the usual problems</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="3 of 4">
<div class="hero-bg" data-bg="assets/images/slides/developers-3.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-jac"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-jac">Handover</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How many snags are still open from your last handover?</h2>
<p>Defects reported in WhatsApp groups, nobody sure what was fixed, and buyers losing trust before they move in.</p>
<div class="actions"><a class="btn btn--primary" href="#cost">What is this costing you?</a><a class="btn btn--glass" href="#how">Where it goes wrong</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="4 of 4">
<div class="hero-bg" data-bg="assets/images/slides/developers-4.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-red"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-red">Banks &amp; investors</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How long does your monthly bank report take?</h2>
<p>Sales, collections and arrears pulled from three spreadsheets, every month, for every lender and investor.</p>
<div class="actions"><a class="btn btn--primary" href="#cost">What is this costing you?</a><a class="btn btn--glass" href="#dev">See the usual problems</a></div>
</div>
</div>
<div class="hero-controls"><button class="hero-arrow hero-prev" aria-label="Previous slide">‹</button><button class="hero-dot" aria-label="Show slide 1" aria-current="true"></button><button class="hero-dot" aria-label="Show slide 2" aria-current="false"></button><button class="hero-dot" aria-label="Show slide 3" aria-current="false"></button><button class="hero-dot" aria-label="Show slide 4" aria-current="false"></button><button class="hero-arrow hero-next" aria-label="Next slide">›</button></div>
</section>
<section class="section" id="dev"><div class="wrap stack-l">
<div class="stack" style="max-width:48rem"><span class="label">Developers</span><h2>The problems that start after the sale.</h2><p class="lead">Most developers only add them up at the first AGM, or when the bank asks for a report.</p></div>
<div class="row" style="align-items:stretch"><div class="grid" style="flex:3 1 520px">
@foreach ([
    ['Service charge not collected after handover', 'Residents move in and some never start paying. The shortfall lands on you or the management company.'],
    ['Buyer and resident payments reconciled by hand', 'Deposits, instalments and service charge arrive by M-Pesa and bank, often with no name attached.'],
    ['Snags reported in ten WhatsApp groups', 'Nobody can say what was reported, when, or whether it was fixed.'],
    ['Bank and investor reports built by hand', 'Sales, collections and arrears per block, rebuilt from spreadsheets every month.'],
    ['Water and power disputes in every estate', 'One meter, many homes, and a bill nobody agrees with.'],
    ['No income once the last unit is sold', 'The building keeps running for years; your involvement and income stop at handover.'],
] as [$h, $p])<div class="card card--blush"><h3>{{ $h }}</h3><p>{{ $p }}</p></div>@endforeach
</div>
<figure class="t-card t-teal" style="flex:2 1 320px"><span class="t-mark" aria-hidden="true">“</span><blockquote>Buyers always ask how the building will be run after handover. Now we show them on their phone, before they sign.</blockquote><figcaption><span class="t-logo">DK</span><span style="display:flex;flex-direction:column"><b>Danaff Kenya Co. Ltd</b><span class="small" style="opacity:.85">Property developer</span></span></figcaption></figure></div>
</div></section>
<section class="section section--blush" id="land"><div class="wrap row">
<div class="stack" style="flex:1 1 380px"><span class="label">Landowners</span><h2>Do you know what you are owed today?</h2><p class="lead">Whether you sell plots on instalments, lease land or partner with a developer, the money is usually spread across a book, a phone and someone else's spreadsheet.</p></div>
<div class="grid" style="flex:1 1 520px">
@foreach ([
    ['Plot buyers behind on instalments', 'You find out when you check the book, and the buyer says they paid.'],
    ['Ground rent and land leases chased by phone', 'Every month the same calls, the same excuses.'],
    ['Your joint-venture share, on trust', 'You learn what was sold or let when the developer tells you.'],
    ['Titles and agreements in a drawer', 'When a buyer disputes a payment, the paper is somewhere else.'],
] as [$h, $p])<div class="card"><h3>{{ $h }}</h3><p>{{ $p }}</p></div>@endforeach
</div>
</div></section>
@include('home.partials.cost-calculator', ['costGroup' => 'developer', 'costGroups' => ['developer', 'rent']])
<section class="section" id="how"><div class="wrap stack-l"><h2>Where it goes wrong, stage by stage.</h2><div class="steps"><div class="step" style="border-color:#FCA5A5"><span class="step-n">01</span><h3>Sell</h3><p class="muted">Buyers fall behind on instalments and balances live in a book.</p></div><div class="step" style="border-color:#F87171"><span class="step-n">02</span><h3>Build</h3><p class="muted">Lenders and investors want reports you rebuild by hand.</p></div><div class="step" style="border-color:#DC2626"><span class="step-n">03</span><h3>Hand over</h3><p class="muted">Snags stay open and service charge starts late, or never.</p></div><div class="step" style="border-color:#991B1B"><span class="step-n">04</span><h3>Manage</h3><p class="muted">Residents stop paying and the estate runs at a loss.</p></div></div>
<div class="card row" style="flex-direction:row;align-items:center;justify-content:space-between"><div class="stack" style="flex:1 1 320px"><span class="label">Worth stopping?</span><h3>Put a number on each stage, and we will show you how to stop it.</h3><p>Two minutes for the numbers, then 30 minutes with our projects team on one of your own projects, with what you would save in shillings.</p></div><div class="stack" style="flex:0 1 260px;gap:8px"><a class="btn btn--primary" href="#cost">What is this costing you?</a><span class="small muted">On site or on video.</span></div></div>
</div></section>
@include('home.partials.investors-abroad')
@include('home.partials.app-download')
@include('partials.android-app-bar', ['label' => 'Get the scharge app'])
<section class="section section--blush"><div class="wrap grid">
<div class="card"><h3>Enterprise pricing</h3><p>Per unit or per plot, agreed per project. Developers get 3 months free on each block handed over through scharge.</p></div>
<div class="card"><h3>Your brand, if you want it</h3><p>Buyer and resident apps in your project's name, powered by scharge. API access for your CRM and accounts. <a href="{{ route('home.api') }}">See white label</a></p></div>
<div class="card"><h3>Money handled properly</h3><p>Buyer instalments go straight to the project’s own bank or escrow account, with every payment receipted and reconciled. Reports your bank and auditors can rely on.</p></div>
</div></section>
<section class="section"><div class="wrap stack-l">
<h2>Your money, your data, our promise.</h2>
<div class="grid">
<div class="card"><h3>Where your money sits</h3><p>Tenants and guests pay by M-Pesa, card or bank through Sharet Pay, and every payment is matched to the right unit. Your rent is settled to your own Paybill, bank or M-Pesa number every 2 hours, Monday to Friday 08:00 to 16:00 and Saturday 08:00 to 12:00, or straight away when you press Settle now. Every shilling is on your statement.</p></div>
<div class="card"><h3>How we protect data</h3><p>We handle tenant and guest data under Kenya’s Data Protection Act, 2019, and the data protection law of every country we launch in. IDs are encrypted, visible only to people you choose, and deleted when you ask.</p></div>
<div class="card section--red" style="border:0"><h3>Free move-in</h3><p style="color:#fff">We import your units, listings and history for free, and your first collection unlocks 2 extra months.</p></div>
</div></div></section>
@endsection
