{{-- "What is this costing you?": the visitor puts hours or KES a month on each problem (ProblemCost's lists), sees the
     yearly total, then books a call; their numbers go with the request. Problem first (owner, 15 Dec 2026).
     $costGroup: the list to start on (rent | developer | shortstay); $costGroups: the lists offered. --}}
@php
    $costGroup = $costGroup ?? 'rent';
    $costGroups = $costGroups ?? ['rent', 'developer', 'shortstay'];
    $groups = ['rent' => 'Landlords, managers, offices and warehouses', 'developer' => 'Developers and estates', 'shortstay' => 'Airbnb, serviced apartments and hotels'];
    $problems = collect(\App\Modules\CRM\Support\ProblemCost::PROBLEMS)->map(fn ($list) => collect($list)->map(fn ($p, $k) => ['key' => $k, 'label' => $p[0], 'unit' => $p[1]])->values());
    $demoCountries = $demoCountries ?? array_map(fn ($c) => $c['name'], \App\Modules\CRM\Support\Countries::ordered());
@endphp
<section class="section section--blush" id="cost" aria-labelledby="cost-h"><span id="talk"></span><div class="wrap stack-l">
<div class="stack" style="max-width:48rem"><span class="label">2 minutes</span><h2 id="cost-h">What is this costing you?</h2><p class="lead">Put a rough number on each problem. Hours a month, or shillings a month. Leave out anything that does not apply.</p></div>
<div class="row" style="align-items:flex-start">
<div class="calc" style="flex:1 1 440px" data-cost data-start="{{ $costGroup }}">
@if (count($costGroups) > 1)<div class="chip-row" role="group" aria-label="Your property">@foreach (array_map(null, $costGroups, array_map(fn ($g) => $groups[$g], $costGroups)) as [$g, $gl])<button type="button" class="chip" data-group="{{ $g }}" aria-pressed="{{ $g === $costGroup ? 'true' : 'false' }}">{{ $gl }}</button>@endforeach</div>@endif
@foreach ($problems->only($costGroups) as $g => $list)
<div class="stack" data-list="{{ $g }}" @if ($g !== $costGroup) hidden @endif style="gap:12px">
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
@once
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
    msg.value = lines.length ? ('What it costs them today (' + location.pathname + '):\n' + lines.join('\n') + '\nStaff time: ' + kes(parseFloat(staff.value) || 30000) + ' a month\nTotal: about ' + kes(month) + ' a month, ' + kes(month * 12) + ' a year').slice(0, 1000) : '';
  }
  box.addEventListener('input', calc);
  box.querySelectorAll('[data-group]').forEach(function (b) { b.addEventListener('click', function () { pick(b.dataset.group); }); });
  document.querySelectorAll('[data-cost-group]').forEach(function (a) { a.addEventListener('click', function () { pick(a.dataset.costGroup); }); });
  pick(box.dataset.start || 'rent');
})();
</script>
@endpush
@endonce
