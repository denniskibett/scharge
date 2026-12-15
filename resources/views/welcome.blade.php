@extends('home.layout')

@section('title', 'scharge | Property management software in Kenya: rent, water & M-Pesa')
@section('description', 'What do late rent, month-end paperwork and water bills cost you? Put a number on it in 2 minutes. Property management for landlords, agents, developers and hosts in Kenya, on M-Pesa.')

@section('header_cta')
<a class="btn btn--primary" href="#cost">Get started</a>
@endsection

@section('content')
@php
$faqs = [
    ['How is my price worked out?', 'Property type, the area band your property is in, and the number of units. One flat price per unit per month by area, from KES 40 in places like Kitengela to KES 100 in Westlands or Kilimani, the same whatever rent you charge. Up to 5 units is free; units 101 to 500 are 15% off, 501 to 1,000 are 25% off and above 1,000 are 40% off.'],
    ['Do I pay for empty units?', 'Vacant or unlisted units are billed at half price, so listings, deposits and history stay live.'],
    ['I have apartments and an Airbnb. One account?', 'Yes. Each property is priced by its own type and area, on one bill and one dashboard.'],
    ['Do you work outside Kenya?', 'We are live in Kenya today, with Uganda, Tanzania and Rwanda next. If you manage property elsewhere in Africa, <a href="#africa">join the waitlist</a> and we will set you up first when we launch in your country. Properties in different countries can sit on one account.'],
    ['I live abroad. Can I be paid in my home country?', 'Yes. We set up a Sharet Pay business account for you during onboarding, so you can send money to your bank at home in USD, KES or other currencies, and pay other Sharet accounts free. Your rent still settles to your own account in Kenya. KYC and account opening are done during onboarding.'],
    ['How do tenants and guests pay?', 'M-Pesa (prompt or Paybill), card or bank transfer. Payments match to the unit automatically and receipts go to both sides.'],
    ['What does the AI assistant do?', 'It drafts payment reminders for late tenants, replies to tenant emails and fixes mistakes it finds in your records, like a unit marked vacant that has a tenant. A person on your team reads each draft and presses Send or Apply. It uses only your own records and works in English and Swahili. It costs KES '.number_format((float) config('packages.ai_seat.price', 2000)).' per user per month, for the people you choose.'],
    ['Can you move my existing tenant list?', 'Yes, free. Send us your Excel sheet or export from your current system and we set it up.'],
    ['When does my money reach me?', 'Tenants and guests pay by M-Pesa, card or bank through Sharet Pay, and every payment is matched to the right unit. Your rent is settled to your own Paybill, bank or M-Pesa number every 2 hours, Monday to Friday 08:00 to 16:00 and Saturday 08:00 to 12:00, or straight away when you press Settle now. Sunday collections go out on Monday morning. Every settlement is on your statement and you get an email when it lands.'],
    ['Are SMS included?', 'Yes: ' . (int) config('packages.sms.included_per_unit', 5) . ' SMS per unit per month are included (bills, reminders and receipts). Above that, each SMS is KES ' . rtrim(rtrim(number_format((float) config('packages.sms.extra_price', 1), 2), '0'), '.') . ', billed on the 1st with any AI assistant users and taken from your settlements.'],
    ['How do hotels pay?', 'Per room per month from KES 250, charged by occupancy from your bookings in scharge: every 2 nights a room is booked counts as 1 day, so a room booked all month pays the full room rate and an empty room pays nothing. You choose only the modules you need (guest billing, power and water per room, staff and payroll, the booking page, the gate, AI reports) and can add more any time. No setup fee.'],
    ['Do I pay a monthly subscription if scharge collects my rent?', 'No. With rent collection you pay a 0.75% processing fee on everything your tenants pay through you (rent, water, service charge and other bills), plus a small transaction charge per settlement, both taken at each 2-hour settlement. No subscription and no bill. Or pay per unit per month instead. Expense management, suppliers and payroll are included.'],
    ['What does it cost per transaction?', 'Tenants pay exactly their rent. Each settlement to you carries a small transaction charge, lower if you are settled to your Sharet Pay business account. Your monthly scharge fee comes off your first collections of the month, so there is no separate bill to pay. Every line is on your statement.'],
    ['Can I get my rent early?', 'Yes, once your rent has come through scharge for 3 months. You can get up to 30% of an average month\'s collections (45% after 4 months, 60% after 5), from our licensed lending partner through Sharet Pay. It costs 9% a month simple interest on the amount advanced, repaid in 3 equal monthly instalments from your settlements: KES 100,000 is KES 127,000 in total, about KES 42,333 a month. No other fees, and you see the full cost before you ask.'],
    ['Can I pay my caretaker, guards and fundis?', 'Yes. Pay salaries, repairs and bills straight from your collections, and every payment is recorded against the property.'],
    ['Is the app free? What paperwork is there?', 'The scharge app is free for you, your staff and your tenants. There is no paperwork: onboarding, KYC, invoices, receipts and statements are all digital, and we set your account up for you.'],
    ['Is my money safe?', 'Your rent is settled to your own Paybill, bank or M-Pesa number every 2 hours in working hours, so it never sits with us for long. White-label clients collect straight into their own Paybill. Every shilling in and out is on your statement.'],
    ['Is tenant data protected?', 'We handle tenant and guest data under Kenya’s Data Protection Act, 2019, and the data protection law of every country we launch in. IDs are encrypted, visible only to people you choose, and deleted when you ask.'],
];
@endphp
{{-- Problem first (owner, 15 Dec 2026): the page names the visitor's problems and asks what they cost; what scharge does comes after they have priced them. --}}
<section class="hero" data-slider aria-roledescription="carousel" aria-label="Highlights">
<div class="hero-slide is-active" role="group" aria-roledescription="slide" aria-label="1 of 4">
<div class="hero-bg" style="background-image:url('{{ asset('assets/images/slides/home-1.jpg') }}')"></div><div class="hero-shade"></div><div class="hero-stripe s-red"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-red">For property managers and agents</span>
<h1 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How many hours did chasing rent cost you last month?</h1>
<p>M-Pesa messages checked one by one, receipts and landlord statements at month end, water bills worked out by hand. Most teams have never added it up.</p>
<div class="actions"><a class="btn btn--primary" href="#cost" data-cost-group="rent">What is this costing you?</a><a class="btn btn--glass" href="#who">See the usual problems</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="2 of 4">
<div class="hero-bg" data-bg="assets/images/slides/home-2.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-teal"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-teal">For developers</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How much service charge went uncollected after handover?</h2>
<p>Residents who never start paying, buyer and resident payments reconciled by hand, and a water dispute in every estate.</p>
<div class="actions"><a class="btn btn--primary" href="#cost" data-cost-group="developer">What is this costing you?</a><a class="btn btn--glass" href="#who">See the usual problems</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="3 of 4">
<div class="hero-bg" data-bg="assets/images/slides/home-3.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-jac"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-jac">For Airbnb hosts and hotels</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How much did commission and double bookings cost you this year?</h2>
<p>A cut of every booking to the platforms, calendars kept by hand, and power bills you cannot trace to a stay.</p>
<div class="actions"><a class="btn btn--primary" href="#cost" data-cost-group="shortstay">What is this costing you?</a><a class="btn btn--glass" href="#who">See the usual problems</a></div>
</div>
</div><div class="hero-slide" role="group" aria-roledescription="slide" aria-label="4 of 4">
<div class="hero-bg" data-bg="assets/images/slides/home-4.jpg"></div><div class="hero-shade"></div><div class="hero-stripe s-gold"></div>
<div class="wrap hero-content">
<span class="hero-kicker k-gold">For landlords &amp; landowners</span>
<h2 class="hero-title" style="font-size:clamp(2.1rem,5.2vw,4.2rem)">How much rent came in late last month?</h2>
<p>Late payers, units standing empty between tenants, and a statement from your agent you have to take on trust.</p>
<div class="actions"><a class="btn btn--primary" href="#cost" data-cost-group="rent">What is this costing you?</a><a class="btn btn--glass" href="#who">See the usual problems</a></div>
</div>
</div>
<div class="hero-controls"><button class="hero-arrow hero-prev" aria-label="Previous slide">‹</button><button class="hero-dot" aria-label="Show slide 1" aria-current="true"></button><button class="hero-dot" aria-label="Show slide 2" aria-current="false"></button><button class="hero-dot" aria-label="Show slide 3" aria-current="false"></button><button class="hero-dot" aria-label="Show slide 4" aria-current="false"></button><button class="hero-arrow hero-next" aria-label="Next slide">›</button></div>
</section>
@php
    // Each kind of owner: the problems they live with (their words, no features) and which list the cost calculator asks about.
    $who = [
        ['Developers', 'developer', 'After handover, who collects?', 'Most developers find out at the first AGM how much service charge never came in.', [
            ['Service charge not collected after handover', 'Residents move in and some never start paying. The shortfall comes out of your pocket.'],
            ['Buyer and resident payments reconciled by hand', 'Instalments, deposits and service charge arrive by M-Pesa and bank with no name attached.'],
            ['Water and power disputes in every estate', 'One meter, many homes, and a bill nobody agrees with.'],
            ['Snags and complaints lost in WhatsApp', 'Buyers report defects in ten chats and nobody can say what was fixed.'],
        ]],
        ['Landlords &amp; owners', 'rent', 'Do you know who paid this month?', 'Most landlords find out when the agent sends a statement, if they send one.', [
            ['Rent that comes in late or not at all', 'Every late tenant is a phone call, an excuse and a month of lost interest.'],
            ['Not knowing who paid until someone tells you', 'You see the money weeks later, already net of costs you never approved.'],
            ['Units standing empty between tenants', 'An empty unit for a month is a month of rent you never get back.'],
            ['Deposits and move-out arguments', 'No photos, no record, and the tenant remembers it differently.'],
        ]],
        ['Property managers', 'rent', 'How much of your team\'s month goes on paperwork?', 'Most agencies have never counted the hours. When they do, it is often a full salary.', [
            ['Chasing tenants and confirming M-Pesa messages', 'Someone checks every message against a list and calls the ones missing.'],
            ['Month end: invoices, receipts and landlord statements', 'Three days of spreadsheets, every month, for every building.'],
            ['Water and service charge worked out by hand', 'Readings on paper, sums in Excel, disputes on the phone.'],
            ['Owners who doubt your statements', 'Every question costs you a call and a little more trust.'],
            ['Every new building means hiring more staff', 'Your growth is capped by how many people you can pay.'],
        ]],
        ['Airbnb &amp; serviced apartments', 'shortstay', 'What does a booking really earn you?', 'After commission, cleaning and power, many hosts earn far less per night than they think.', [
            ['Commission on every booking', 'Repeat and local guests still book through the platforms and pay their cut.'],
            ['Double bookings and calendars kept by hand', 'One missed update and two guests arrive for the same night.'],
            ['Turnovers you cannot check', 'You hear about a bad clean from the next guest\'s review.'],
            ['Power and water you cannot trace to a stay', 'The token runs out mid-stay and you never know which guest used what.'],
        ]],
        ['Hotels', 'shortstay', 'How long does it take to know last night\'s revenue?', 'For many lodges and boutique hotels it is the next morning, from a spreadsheet.', [
            ['Deposits and payments matched by hand', 'M-Pesa, card and cash in three places and one tired accountant.'],
            ['Corporate and long-stay bills paid late', 'Invoices chased for weeks while the room is already let again.'],
            ['Housekeeping run on paper', 'Rooms ready late because nobody knew the guest had left.'],
            ['No live view of occupancy and revenue', 'Decisions made on last month\'s numbers.'],
        ]],
        ['Offices', 'rent', 'Which tenants are you chasing this month?', 'Corporate tenants pay late when their invoices are wrong.', [
            ['Corporate tenants paying late', 'Their finance team wants a proper VAT invoice before anything moves.'],
            ['Service charge and parking billed by hand', 'Every suite is different and every month the sums start again.'],
            ['eTIMS invoices done separately', 'The same bill typed twice, once for the tenant and once for KRA.'],
            ['Facilities complaints with no record', 'A lift, a leak, a light, and no way to show when it was fixed.'],
        ]],
        ['Warehouses', 'rent', 'Is every bay paying for what it uses?', 'Shared power and water often end up on the landlord\'s bill.', [
            ['Power and water you cannot bill per bay', 'One meter for the park, and the heaviest user pays the same as the rest.'],
            ['Lease escalations missed', 'The annual increase is in the lease, not in the invoice.'],
            ['No record of who came through the gate', 'Trucks, drivers and times in a book that nobody reads.'],
            ['Common area charges argued over', 'Every tenant thinks the split is unfair.'],
        ]],
        ['Tenants', null, 'Paid your rent and still waiting for a receipt?', 'Ask your landlord or manager to invite you. It is always free for tenants.', [
            ['Paying and waiting for a receipt', 'You sent the M-Pesa. Now you wait to be told it arrived.'],
            ['Water bills you cannot check', 'A number on a paper, with no reading to compare.'],
            ['Repairs that take weeks', 'You report it, then report it again.'],
            ['Visitors stuck at the gate', 'A call to the guard every time someone comes to see you.'],
        ]],
    ];
    $groups = ['rent' => 'Landlords, managers, offices and warehouses', 'developer' => 'Developers and estates', 'shortstay' => 'Airbnb, serviced apartments and hotels'];
    $problems = collect(\App\Modules\CRM\Support\ProblemCost::PROBLEMS)->map(fn ($list) => collect($list)->map(fn ($p, $k) => ['key' => $k, 'label' => $p[0], 'unit' => $p[1]])->values());
@endphp
<section class="section" id="who" data-tabs><div class="wrap stack-l">
<div class="stack" style="max-width:48rem"><span class="label">The problems nobody adds up</span><h2>Pick your property. See what it is costing you.</h2></div>
<div role="tablist" aria-label="Choose your property type" class="tabs">@foreach ($who as $i => $w)<button role="tab" class="tab" id="tab-{{ $i }}" aria-controls="aud-{{ $i }}">{!! $w[0] !!}</button>@endforeach</div>
@foreach ($who as $i => [$label, $group, $title, $lead, $items])
<div role="tabpanel" id="aud-{{ $i }}" aria-labelledby="tab-{{ $i }}" class="panel" hidden>
<div class="stack"><h3>{{ $title }}</h3><p class="lead">{{ $lead }}</p>
@if ($group)<div class="pitch"><span class="label">Put a number on it</span><p>Two minutes: a rough figure for each, and you see what they cost you in a year. If that is worth stopping, we will show you how.</p></div>
<div class="actions"><a class="btn btn--primary" href="#cost" data-cost-group="{{ $group }}">What is this costing you?</a></div>
@else<div class="actions"><a class="btn btn--primary" href="{{ route('home.developers') }}#app">Get the free app</a></div>@endif</div>
<div class="grid">@foreach ($items as [$h, $p])<div class="card"><h3>{{ $h }}</h3><p>{{ $p }}</p></div>@endforeach</div>
</div>
@endforeach
</div></section>
<section class="section section--blush" id="cost" aria-labelledby="cost-h"><div class="wrap stack-l">
<div class="stack" style="max-width:48rem"><span class="label">2 minutes</span><h2 id="cost-h">What is this costing you?</h2><p class="lead">Put a rough number on each problem. Hours a month, or shillings a month. Leave out anything that does not apply.</p></div>
<div class="row" style="align-items:flex-start">
<div class="calc" style="flex:1 1 440px" data-cost>
<div class="chip-row" role="group" aria-label="Your property">@foreach ($groups as $g => $gl)<button type="button" class="chip" data-group="{{ $g }}" aria-pressed="{{ $g === 'rent' ? 'true' : 'false' }}">{{ $gl }}</button>@endforeach</div>
@foreach ($problems as $g => $list)
<div class="stack" data-list="{{ $g }}" @if ($g !== 'rent') hidden @endif style="gap:12px">
@foreach ($list as $p)
<label class="cost-row"><span>{{ $p['label'] }}</span><span class="cost-in"><input type="number" inputmode="decimal" min="0" step="any" placeholder="0" data-key="{{ $p['key'] }}" data-unit="{{ $p['unit'] }}" data-label="{{ $p['label'] }}"><small>{{ $p['unit'] === 'hours' ? 'hours a month' : 'KES a month' }}</small></span></label>
@endforeach
</div>
@endforeach
<label class="cost-row"><span>What a month of staff time costs you <small class="muted">(salary, to turn hours into shillings)</small></span><span class="cost-in"><input type="number" inputmode="decimal" min="0" step="any" value="{{ \App\Modules\CRM\Support\ProblemCost::DEFAULT_STAFF_COST }}" data-staff><small>KES a month</small></span></label>
<div class="result" aria-live="polite"><span class="small muted">What these cost you</span><span class="amount" data-year>KES 0</span><span class="small muted">a year · <span data-month>KES 0</span> a month</span></div>
</div>
<div class="stack" style="flex:1 1 360px;background:#fff;border-radius:24px;padding:clamp(18px,3vw,26px);box-shadow:var(--shadow-m)">
<h3 style="font-family:var(--font-display)">If that is worth stopping, we will show you how.</h3>
<p class="muted">On one of your own properties, in 30 minutes, with what you would save in shillings. Your numbers come with your request.</p>
<form class="form" method="POST" action="{{ route('site.demo.store') }}" data-remote novalidate>@csrf<div class="fields form">
<label for="c-name">Your name</label><input id="c-name" name="name" type="text" autocomplete="name" required maxlength="120">
<label for="c-company">Company</label><input id="c-company" name="company" type="text" autocomplete="organization" required maxlength="190">
<label for="c-phone">Phone or WhatsApp</label><input id="c-phone" name="phone" type="tel" autocomplete="tel" required maxlength="40" placeholder="0712 345 678">
<label for="c-email">Email <span class="muted" style="font-weight:400">(optional)</span></label><input id="c-email" name="email" type="email" autocomplete="email" maxlength="190">
<label for="c-country">Country</label><select id="c-country" name="country" required>@foreach ($demoCountries as $code => $name)<option value="{{ $code }}" @selected($code === 'KE')>{{ $name }}</option>@endforeach</select>
<label for="c-size">Units, rooms or plots</label><input id="c-size" name="units" type="number" min="1" max="1000000" required>
<input type="hidden" name="project_type" value="Rental buildings" data-project>
<input type="hidden" name="message" value="" data-message>
<input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
<button class="btn btn--primary" type="submit">Show me how to stop it</button></div>
<div class="thanks stack" tabindex="-1"><h3>Thank you.</h3><p class="muted">We have your numbers. We will call within one working day to set a time.</p><button type="button" class="btn btn--ghost" data-reset>Send another request</button></div></form>
</div>
</div>
</div></section>
<section class="section"><div class="wrap stack-l"><h2>How it works.</h2><div class="steps">
<div class="step"><span class="step-n">01</span><h3>Put a number on it</h3><p class="muted">Two minutes: what chasing rent, month end and late payers cost you today.</p></div>
<div class="step"><span class="step-n">02</span><h3>See what you would save</h3><p class="muted">On a call, on one of your own properties, in shillings, after our fee.</p></div>
<div class="step"><span class="step-n">03</span><h3>Stop it</h3><p class="muted">We move your units and tenants for you, free. Most owners are collecting within the week.</p></div>
</div></div></section>
<section class="section section--blush" id="africa"><div class="wrap stack-l">
<div class="stack" style="max-width:48rem"><span class="label">Built in Kenya, made for Africa</span><h2>Starting in Kenya. Growing across Africa.</h2><p class="lead">We started where mobile money started. scharge is live in Kenya today and launches next in Uganda, Tanzania and Rwanda, with local mobile money, local currency and local tax rules in each country.</p></div>
<div class="countries">
<div class="card country country--live"><div class="country-top"><span class="cc-badge">KE</span><span class="badge badge--live">Live</span></div><h3>Kenya</h3><p>M-Pesa, Airtel Money, card and bank. KRA eTIMS invoices and rental income tax. Prices in KES.</p></div>
<div class="card country"><div class="country-top"><span class="cc-badge">UG</span><span class="badge badge--soon">Next</span></div><h3>Uganda</h3><p>MTN MoMo, Airtel Money and bank. Prices in UGX.</p></div>
<div class="card country"><div class="country-top"><span class="cc-badge">TZ</span><span class="badge badge--soon">Next</span></div><h3>Tanzania</h3><p>M-Pesa, Airtel Money, Mixx by Yas and bank. Prices in TZS.</p></div>
<div class="card country"><div class="country-top"><span class="cc-badge">RW</span><span class="badge badge--soon">Next</span></div><h3>Rwanda</h3><p>MTN MoMo, Airtel Money and bank. Prices in RWF.</p></div>
<div class="card country country--more"><div class="country-top"><span class="cc-badge">+</span></div><h3>The rest of Africa</h3><p>Tell us where your properties are and we will set you up first when we launch there.</p></div>
</div>
<form class="waitlist" method="POST" action="{{ route('site.waitlist.store') }}" data-remote novalidate>@csrf<div class="fields"><div class="stack" style="gap:4px;flex:1 1 100%"><b>Property outside Kenya?</b><span class="small muted">Join the waitlist for your country.</span></div><label class="visually-hidden" for="w-name">Your name</label><input id="w-name" name="name" required maxlength="120" placeholder="Your name" autocomplete="name" value="{{ old('name') }}"><label class="visually-hidden" for="w-contact">Phone or email</label><input id="w-contact" name="contact" required maxlength="190" placeholder="Phone or email" autocomplete="email" value="{{ old('contact') }}"><label class="visually-hidden" for="w-country">Country</label><select id="w-country" name="country" required><option value="">Country</option>@foreach ($waitlistCountries as $code => $name)<option value="{{ $code }}" @selected(old('country') === $code)>{{ $name }}</option>@endforeach</select><label class="visually-hidden" for="w-company">Company (optional)</label><input id="w-company" name="company" maxlength="190" placeholder="Company (optional)" autocomplete="organization" value="{{ old('company') }}"><input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true"><button class="btn btn--primary" type="submit">Join the waitlist</button></div><div class="thanks" tabindex="-1"><b>You are on the list.</b><span class="muted">We will message you as soon as scharge opens in your country.</span><button type="button" class="link-btn" data-reset>Add another country</button></div></form>
</div></section>
@include('home.partials.investors-abroad')
<section class="section section--sand" id="get-paid" aria-labelledby="gp-h"><div class="wrap stack-l">
<div class="stack" style="max-width:48rem"><span class="label">How you get paid</span><h2 id="gp-h">Rent in, settled to you every 2 hours.</h2><p class="lead">Tenants pay exactly their rent. You get it in your own account the same day, with every shilling on your statement.</p></div>
<div class="grid">
<div class="card"><h3>Tenants pay their way</h3><p>M-Pesa prompt, Paybill, card or bank through Sharet Pay. Each payment is matched to the right house automatically, and both sides get a receipt.</p></div>
<div class="card"><h3>Settled every 2 hours</h3><p>To your own Paybill, bank or M-Pesa number, Monday to Friday 08:00 to 16:00 and Saturday 08:00 to 12:00. In a hurry? Press Settle now.</p></div>
<div class="card"><h3>No separate bill</h3><p>Your monthly scharge fee comes off your first collections of the month, and each settlement carries a small transaction charge. All on your statement.</p></div>
<div class="card"><h3>Pay staff and fundis</h3><p>Pay your caretaker, guards, cleaners and repairs straight from your collections, with zero paperwork and a free app for everyone.</p></div>
<div class="card"><h3>Rent advance</h3><p>Collect through scharge for 3 months and get up to 60% of a month's rent ahead of time from our licensed lending partner, through Sharet Pay. 9% a month on the amount, repaid from your settlements over 3 months.</p></div>
<div class="card"><h3>Send money abroad</h3><p>We set up a Sharet Pay business account for you, so you can pay owners, family or suppliers abroad in USD, KES and other currencies.</p></div>
</div>
</div></section>
<section class="section" id="pricing"><div class="wrap stack-l">
<div class="stack"><h2>Priced by where your property is.</h2><p class="lead">A bedsitter in Kitengela and an office suite in Westlands shouldn't cost the same to manage. Pick your property type and area for one flat monthly price per unit.</p></div>
<div class="card" style="max-width:48rem"><h3>Two ways to pay</h3><p><b>Rent collection:</b> let scharge collect your rent and pay <b>{{ rtrim(rtrim(number_format((float) config('settlement.processing.percent', 0.75), 2), '0'), '.') }}% of what we collect</b> plus a small transaction charge per settlement, taken at each 2-hour settlement. It covers everything your tenants pay through you (rent, water, service charge and other bills), with no subscription and no bill. <b>Per unit per month:</b> your area price below for each unit, plus a small transaction charge per settlement. Expense management, suppliers and payroll are included either way. <b>Hotels and short stays</b> pay per room by occupancy: every 2 nights a room is booked counts as 1 day, so a full month costs the room rate and an empty room nothing; pick only the modules you need.</p></div>
<div class="row" style="align-items:flex-start">
<div class="calc" id="calc" style="flex:1 1 420px">
<b>How you pay</b><div class="chip-row"><button type="button" class="chip" data-model="unit" aria-pressed="true">Per unit per month</button><button type="button" class="chip" data-model="collect" aria-pressed="false">Rent collection ({{ rtrim(rtrim(number_format((float) config('settlement.processing.percent', 0.75), 2), '0'), '.') }}% of what we collect)</button></div>
<b>1. Property type</b><div class="chip-row"><button type="button" class="chip" data-type="0" aria-pressed="false">Apartments</button><button type="button" class="chip" data-type="1" aria-pressed="false">Airbnb &amp; serviced</button><button type="button" class="chip" data-type="2" aria-pressed="false">Hotels</button><button type="button" class="chip" data-type="3" aria-pressed="false">Offices</button><button type="button" class="chip" data-type="4" aria-pressed="false">Warehouses</button></div>
<b>2. Area</b><div class="band-grid">@foreach (config('packages.price_list.bands') as $bi => $bd)<button type="button" class="band" data-band="{{ $bi }}" aria-pressed="false"><b>{{ $bd['name'] }} · <span class="band-rate"></span></b><small>{{ $bd['eg'] }}</small></button>@endforeach</div>
<label class="range-label" for="units"><span>3. Number of <span id="unit-word">units</span></span><b id="units-out">60</b></label>
<input id="units" type="range" min="1" max="600" step="1" value="60">
<label class="range-label" for="vacant"><span>Vacant or unlisted (half price)</span><b id="vacant-out">4</b></label>
<input id="vacant" type="range" min="0" max="36" step="1" value="4">
<div id="rent-row" hidden><label class="range-label" for="rent"><span>Average rent per <span class="unit-word2">unit</span> (KES)</span><b id="rent-out">15,000</b></label>
<input id="rent" type="range" min="2000" max="200000" step="500" value="15000"></div>
<div id="pkg-row"><b>4. Package</b><div class="chip-row" id="pkg-chips">@foreach (config('packages.packages') as $pk => $pp)<button type="button" class="chip" data-pkg="{{ $pk }}" aria-pressed="false">{{ $pp['label'] }}{{ $pp['per_unit'] ? ' +KES '.$pp['per_unit'] : '' }}</button>@endforeach</div><p class="small muted" id="pkg-blurb" style="margin:-4px 0 6px"></p>
<label class="check"><span>Pay yearly: 12 months for the price of 10</span><input id="yearly" type="checkbox" checked></label></div>
<div class="result" aria-live="polite"><span class="small muted" id="summary"></span><span class="amount" id="monthly"></span><span class="small muted">per month</span><span class="small muted" id="bill"></span><a class="btn btn--light" href="{{ route('home.developers') }}#talk" style="align-self:flex-start;margin-top:6px">Send me this quote</a></div>
</div>
<div class="stack" style="flex:1 1 420px">
<div class="table-wrap"><table id="price-table"><caption class="visually-hidden">Price list, KES per unit per month</caption><thead><tr><th>Type</th>@foreach (config('packages.price_list.bands') as $bd)<th class="num">{{ $bd['name'] }}</th>@endforeach</tr></thead><tbody>@foreach (config('packages.price_list.types') as $ti => $t)<tr><th scope="row">{{ $t['name'] }}<br><span class="small muted">per {{ $t['unit'] }}</span></th>@foreach ($t['rates'] as $bi => $r)<td class="num" data-t="{{ $ti }}" data-b="{{ $bi }}">{{ number_format($r) }}</td>@endforeach</tr>@endforeach</tbody></table></div>
@php $pkgs = config('packages.packages'); $cat = \App\Support\Modules::CATALOGUE; $mods = \App\Support\Packages::choosable(); @endphp
<div class="table-wrap" id="packages"><table><caption style="text-align:left;font-weight:600;padding-bottom:6px">Jenga Yako: build what you need, KES per unit per month on top of your price</caption><thead><tr><th>Module</th>@foreach ($pkgs as $pp)<th class="num">{{ $pp['label'] }}<br><span class="small muted">{{ $pp['en'] }} · {{ $pp['per_unit'] ? '+KES '.$pp['per_unit'] : 'included' }}</span></th>@endforeach</tr></thead><tbody>
<tr><th scope="row">Properties, tenants, invoices, M-Pesa Paybill &amp; Till, team</th>@foreach ($pkgs as $pp)<td class="num">&#10003;</td>@endforeach</tr>
@foreach ($mods as $m)<tr><th scope="row">{{ $cat[$m]['label'] }}</th>@foreach ($pkgs as $pp)<td class="num">{!! in_array($m, $pp['modules'], true) ? '&#10003;' : '<span class="small muted">+KES '.(config('packages.addons.'.$m) ?? '').'</span>' !!}</td>@endforeach</tr>@endforeach
</tbody></table><p class="small muted" style="margin-top:6px">Start from Msingi and add single modules, or take a bundle: Kukua costs KES 30 a unit instead of 40 for its modules one by one. Your dashboard shows the exact monthly fee for your own units before you change anything.</p></div>
<div class="table-wrap"><table><caption style="text-align:left;font-weight:600;padding-bottom:6px">{{ config('packages.all_in.label') }}: everything in scharge (the AI assistant is KES {{ number_format((float) config('packages.ai_seat.price', 2000)) }} per user)</caption><thead><tr><th>Property</th>@foreach (array_reverse(config('packages.price_list.bands')) as $bd)<th class="num">{{ $bd['name'] }}</th>@endforeach</tr></thead><tbody>
@foreach (config('packages.price_list.types') as $t)<tr><th scope="row">{{ $t['name'] }}<br><span class="small muted">per {{ $t['unit'] }}</span></th>@foreach (array_reverse($t['rates']) as $r)<td class="num">{{ number_format($r + config('packages.all_in.per_unit')) }}</td>@endforeach</tr>@endforeach
</tbody></table><p class="small muted" style="margin-top:6px">{{ config('packages.all_in.blurb') }} Single modules on top of a bundle are KES per unit with a minimum of KES {{ number_format(config('packages.addon_minimum')) }} a month per business. Pay monthly by M-Pesa, or yearly and get 2 months free.</p></div>
<div class="card"><h3>Included on every plan</h3><p>M-Pesa and bank collection, automatic reminders, receipts, repairs, owner statements, Excel export. Tenants, guests and field staff never pay.</p></div>
<div class="card"><h3>Volume and developers</h3><p>Free up to 5 units. Above that, a minimum of KES 1,000 a month per account, not per property. Units 101 to 500 are 15% off, 501 to 1,000 are 25% off and every unit above 1,000 is 40% off. Developers get 3 months free on each new block handed over through scharge.</p></div>
</div></div>
<p class="small muted">Prices are for Kenya, in KES; each new country gets local pricing in its own currency. Area bands are examples; our team confirms your band at sign-up. Launch offer: your first collection unlocks 2 extra months free.</p>
</div></section>
<section class="section section--sand t-section" data-testimonials aria-labelledby="t-h"><div class="wrap">
<div class="t-head"><div class="stack"><span class="label">What owners say</span><h2 id="t-h">From developers to Airbnb hosts.</h2></div>
<div class="t-nav"><button type="button" class="t-btn t-btn--solid t-pause" aria-pressed="false" aria-label="Pause moving testimonials"><span class="t-pause-icon" aria-hidden="true"></span></button></div></div></div>
<div class="t-viewport"><div class="t-track"><div class="t-set"><figure class="t-card t-teal"><span class="t-mark" aria-hidden="true">“</span>
<blockquote>Buyers always ask how the building will be run after handover. Now we show them on their phone, before they sign.</blockquote><figcaption><span class="t-logo">DK</span><span style="display:flex;flex-direction:column"><b>Danaff Kenya Co. Ltd</b><span class="small" style="opacity:.85">Property developer</span></span></figcaption></figure><figure class="t-card t-jac"><span class="t-mark" aria-hidden="true">“</span>
<blockquote>Airbnb and Booking.com used to sell the same night twice. Now one calendar closes the other, and my cleaner sends photos of every turnover.</blockquote><figcaption><span class="t-logo">MM</span><span style="display:flex;flex-direction:column"><b>Arlene Chebet</b><span class="small" style="opacity:.85">Maji Mazuri Airbnbs</span></span></figcaption></figure><figure class="t-card t-white"><span class="t-mark" aria-hidden="true">“</span>
<blockquote>Every owner can see what service charge came in and where it went. The AGM was the shortest we have ever had.</blockquote><figcaption><span class="t-logo">HC</span><span style="display:flex;flex-direction:column"><b>Harlequins Court HOA</b><span class="small" style="opacity:.85">Owners’ association</span></span></figcaption></figure></div></div></div>
</section>
<section class="section section--blush" id="faq"><div class="wrap stack-l" style="max-width:860px"><h2>Quick answers</h2><div class="faq stack">@foreach ($faqs as [$q, $a])<details><summary>{{ $q }}</summary><p>{!! $a !!}</p></details>@endforeach</div></div></section>
<section class="section section--red"><div class="wrap row" style="align-items:center;justify-content:space-between"><div class="stack"><h2>Worth stopping? We will show you how.</h2><p>Put a number on your problems first. We move your units and tenants for free.</p></div><div class="actions"><a class="btn btn--light" href="#cost">What is this costing you?</a><a class="btn btn--glass" href="#pricing">See prices</a></div></div></section>
@endsection

@push('styles')
<style>
.cost-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 16px;font-weight:500}
.cost-row>span:first-child{flex:1 1 220px}
.cost-in{display:flex;align-items:center;gap:8px}
.cost-in input{width:120px;min-height:44px;padding:0 12px;border-radius:12px;border:1px solid var(--line);font:1rem var(--font-body);text-align:right}
.cost-in input:focus{outline:2px solid var(--rose);border-color:var(--red)}
.cost-in small{width:96px;color:var(--muted)}
</style>
@endpush

@push('scripts')
<script>
(function () {
  var box = document.querySelector('[data-cost]'); if (!box) return;
  var form = document.querySelector('#cost form'), msg = form.querySelector('[data-message]'), proj = form.querySelector('[data-project]');
  var staff = box.querySelector('[data-staff]'), group = 'rent';
  var projects = { rent: 'Rental buildings', developer: 'Apartments, off-plan', shortstay: 'Airbnb, serviced apartments or hotel' };
  var kes = function (v) { return 'KES ' + Math.round(v).toLocaleString('en-KE'); };
  function pick(g) {
    group = g;
    box.querySelectorAll('[data-group]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.group === g ? 'true' : 'false'); });
    box.querySelectorAll('[data-list]').forEach(function (l) { l.hidden = l.dataset.list !== g; });
    proj.value = projects[g] || projects.rent; calc();
  }
  function calc() {
    var hourly = (parseFloat(staff.value) || 30000) / 176, month = 0, lines = [];
    box.querySelectorAll('[data-list="' + group + '"] input').forEach(function (i) {
      var v = Math.max(0, parseFloat(i.value) || 0); if (!v) return;
      var c = i.dataset.unit === 'hours' ? v * hourly : v; month += c;
      lines.push('- ' + i.dataset.label + ': ' + (i.dataset.unit === 'hours' ? v + ' hours a month' : kes(v) + ' a month'));
    });
    box.querySelector('[data-month]').textContent = kes(month);
    box.querySelector('[data-year]').textContent = kes(month * 12);
    msg.value = lines.length ? ('What it costs them today (homepage):\n' + lines.join('\n') + '\nStaff time: ' + kes(parseFloat(staff.value) || 30000) + ' a month\nTotal: about ' + kes(month) + ' a month, ' + kes(month * 12) + ' a year').slice(0, 1000) : '';
  }
  box.addEventListener('input', calc);
  box.querySelectorAll('[data-group]').forEach(function (b) { b.addEventListener('click', function () { pick(b.dataset.group); }); });
  document.querySelectorAll('[data-cost-group]').forEach(function (a) { a.addEventListener('click', function () { pick(a.dataset.costGroup); }); });
  pick('rent');
})();
</script>
@endpush

@push('page_data')
<script type="application/json" id="pricing-data">{!! json_encode(config('packages.price_list') + ['processing_percent' => (float) config('settlement.processing.percent', 0.75)] + ['packages' => collect(config('packages.packages'))->map(fn ($p) => ['label' => $p['label'], 'en' => $p['en'], 'per_unit' => $p['per_unit'], 'blurb' => $p['blurb']])] + ['audienceType' => [0, 0, 0, 1, 2, 3, 4, 0]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@push('jsonld')
{!! \App\Support\Seo::script(\App\Support\Seo::softwareApplication()) !!}
{!! \App\Support\Seo::script(\App\Support\Seo::faq($faqs)) !!}
@endpush
