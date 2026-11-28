{{-- Rent advance (App\Services\RentAdvance): credit ahead of time from our licensed lending partner, through Sharet Pay; instalments come off settlements. --}}
@php $e = $advance['eligibility']; $cur = $advance['current']; $rate = $advance['rate']; $term = $advance['term']; @endphp
<div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]" x-data="{ amt: {{ (int) min($e['limit'], max($advance['minimum'], $e['limit'] / 2)) }}, rate: {{ $rate }}, term: {{ in_array($term, $advance['terms'] ?? [$term]) ? $term : ($advance['terms'][0] ?? $term) }} }">
  <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Rent advance</h3>
  @if ($cur)
    @php $left = max(0, (float) $cur->total - (float) $cur->repaid); @endphp
    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
      KES {{ number_format($cur->amount) }} advance · {{ ['requested' => 'waiting for approval', 'approved' => 'approved, being paid to you', 'disbursed' => 'paid to you'][$cur->status] ?? $cur->status }}.
      @if ($cur->status === 'disbursed') KES {{ number_format($cur->instalment) }} a month comes off your settlements; KES {{ number_format($left) }} of KES {{ number_format($cur->total) }} left. @else You will repay KES {{ number_format($cur->instalment) }} a month for {{ $cur->term_months }} months (KES {{ number_format($cur->total) }} in total). @endif
    </p>
  @elseif ($e['eligible'])
    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">Because your rent comes through scharge, you can get up to <b>KES {{ number_format($e['limit']) }}</b> now ({{ $e['share'] }}% of your average monthly collections of KES {{ number_format($e['average']) }}), from {{ config('credit.partner_label') }}. You repay from your settlements over {{ implode(', ', array_slice($advance['terms'] ?? [$term], 0, -1)) }}{{ count($advance['terms'] ?? [$term]) > 1 ? ' or ' : '' }}{{ last($advance['terms'] ?? [$term]) }} months, as you choose.</p>
    <form method="POST" action="{{ route('billing.advance') }}" class="mt-4 space-y-3" onsubmit="return confirm('Ask for a rent advance of KES ' + Number(amt).toLocaleString('en-KE') + '?')">
      @csrf
      @if (count($advance['terms'] ?? []) > 1)
        <div class="flex flex-wrap items-center gap-2 text-sm"><span class="text-gray-500">Repay over</span>
          @foreach ($advance['terms'] as $t)
            <label class="cursor-pointer rounded-lg border px-3 py-1" :class="term == {{ $t }} ? 'border-brand-500 text-brand-600' : 'border-gray-200 dark:border-gray-700'"><input type="radio" name="term" value="{{ $t }}" x-model.number="term" class="sr-only">{{ $t }} months</label>
          @endforeach
        </div>
      @else
        <input type="hidden" name="term" :value="term">
      @endif
      <input type="range" name="amount" min="{{ (int) $advance['minimum'] }}" max="{{ (int) $e['limit'] }}" step="500" x-model.number="amt" class="w-full">
      <div class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <div><div class="text-xs text-gray-500">You get</div><b x-text="'KES ' + amt.toLocaleString('en-KE')"></b></div>
        <div><div class="text-xs text-gray-500" x-text="'Interest (' + rate + '% a month, ' + term + ' months)'"></div><b x-text="'KES ' + Math.round(amt * rate / 100 * term).toLocaleString('en-KE')"></b></div>
        <div><div class="text-xs text-gray-500">You repay in total</div><b x-text="'KES ' + Math.round(amt * (1 + rate / 100 * term)).toLocaleString('en-KE')"></b></div>
        <div><div class="text-xs text-gray-500">Each month, from settlements</div><b x-text="'KES ' + Math.round(amt * (1 + rate / 100 * term) / term).toLocaleString('en-KE')"></b></div>
      </div>
      <p class="text-xs text-gray-500">Simple interest of {{ $rate }}% a month on the amount advanced ({{ $rate * 12 }}% a year). No other fees. We confirm within one working day.</p>
      <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Ask for this advance</button>
    </form>
  @else
    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $e['reason'] }} Landlords who collect through scharge can get up to {{ max(config('credit.limits')) }}% of a month's collections ahead of time, repaid from settlements.</p>
  @endif
</div>
