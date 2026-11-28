{{-- Room to negotiate (NegotiatedPrice): only once the deal is serious. Included on crm/show under Deal. --}}
@php
    $neg = (array) ($company->profile('negotiated') ?? []);
    $types = config('packages.price_list.types'); $bands = config('packages.price_list.bands');
    $canNeg = \App\Modules\CRM\Support\NegotiatedPrice::allowed($company);
    $max = \App\Modules\CRM\Support\NegotiatedPrice::maxDiscount();
@endphp
@if ($canNeg || $neg)
<section class="{{ $card }} space-y-3" aria-labelledby="neg-h" x-data="{ open: false, t: 0, b: {{ count($bands) - 1 }}, rates: @js(array_column($types, 'rates')), p: '' }">
    <div class="flex items-center justify-between"><h2 id="neg-h" class="{{ $h }}">Agreed price</h2>@if ($canNeg)<button type="button" @click="open = !open" class="text-sm font-medium text-brand-500" x-text="open ? 'Close' : '{{ $neg ? 'Change' : 'Negotiate' }}'"></button>@endif</div>
    @if ($neg)
        <p class="text-sm text-gray-700 dark:text-gray-200"><b>KES {{ number_format($neg['price']) }}</b> per unit · {{ $neg['discount'] }}% off KES {{ number_format($neg['list']) }} ({{ $neg['band'] }})</p>
        <p class="text-xs text-gray-500">{{ ['agreed' => 'Agreed: becomes their billing price when the deal is Won.', 'pending' => 'Waiting for a sysadmin: more than '.$max.'% off list.', 'approved' => 'Approved: becomes their billing price when the deal is Won.', 'applied' => 'Their billing price now.'][$neg['status']] ?? '' }}@if (! empty($neg['note'])) · {{ $neg['note'] }}@endif</p>
        @if (($neg['status'] ?? '') === 'pending' && auth()->user()->hasRole('sysadmin'))
            <form method="POST" action="{{ route('crm.companies.price.approve', $company) }}">@csrf<button class="{{ $btn }}">Approve {{ $neg['discount'] }}% off</button></form>
        @endif
    @else
        <p class="text-xs text-gray-500">Serious client? Agree a price per unit below the list. Up to {{ $max }}% off is yours to give; more needs a sysadmin.</p>
    @endif
    @if ($canNeg)
    <form method="POST" action="{{ route('crm.companies.price', $company) }}" x-show="open" x-cloak class="space-y-3 border-t border-gray-100 pt-3 dark:border-gray-800">
        @csrf
        <div class="grid grid-cols-2 gap-3">
            <div><label class="{{ $label }}">Property type</label><select name="type" x-model.number="t" class="{{ $field }}">@foreach ($types as $i => $ty)<option value="{{ $i }}">{{ $ty['name'] }}</option>@endforeach</select></div>
            <div><label class="{{ $label }}">Area</label><select name="band" x-model.number="b" class="{{ $field }}">@foreach ($bands as $i => $bd)<option value="{{ $i }}">{{ $bd['name'] }}</option>@endforeach</select></div>
        </div>
        <p class="text-xs text-gray-500">List price: <b x-text="'KES ' + rates[t][b].toLocaleString('en-KE')"></b> · lowest without approval: <b x-text="'KES ' + Math.ceil(rates[t][b] * {{ (100 - $max) / 100 }}).toLocaleString('en-KE')"></b></p>
        <div><label class="{{ $label }}">Agreed price per unit (KES)</label><input name="price" type="number" min="1" step="1" x-model="p" required class="{{ $field }}"></div>
        <div><label class="{{ $label }}">Why (optional)</label><input name="note" maxlength="500" class="{{ $field }}" placeholder="e.g. 300 units, 2-year commitment"></div>
        <button class="{{ $btn }}">Save agreed price</button>
    </form>
    @endif
</section>
@endif
