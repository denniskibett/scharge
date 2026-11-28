{{-- CRM: the company's rent advances (RentAdvance). Sysadmins approve, decline or mark paid out. --}}
@php $advances = \App\Services\RentAdvance::installed() ? \Illuminate\Support\Facades\DB::table('rent_advances')->where('company_id', $company->id)->latest('id')->limit(5)->get() : collect(); @endphp
@if ($advances->isNotEmpty())
<section class="{{ $card }} space-y-3" aria-labelledby="adv-h">
    <h2 id="adv-h" class="{{ $h }}">Rent advances</h2>
    @foreach ($advances as $a)
        <div class="rounded-lg border border-gray-100 p-3 text-sm dark:border-gray-800">
            <div class="flex flex-wrap justify-between gap-2"><b>KES {{ number_format($a->amount) }}</b><span class="text-xs uppercase text-gray-500">{{ $a->status }}</span></div>
            <div class="text-xs text-gray-500">{{ $a->term_months }} months at {{ rtrim(rtrim($a->rate_monthly, '0'), '.') }}% a month · KES {{ number_format($a->instalment) }} a month · total KES {{ number_format($a->total) }} · repaid KES {{ number_format($a->repaid) }}@php $b = json_decode((string) $a->basis, true); @endphp @if ($b) · basis {{ $b['months'] }} months, avg KES {{ number_format($b['average']) }}, {{ $b['share'] }}%@endif</div>
            @if (auth()->user()->hasRole('sysadmin') && in_array($a->status, ['requested', 'approved'], true))
                <div class="mt-2 flex flex-wrap gap-2">
                    @if ($a->status === 'requested')
                        <form method="POST" action="{{ route('crm.companies.advance', [$company, $a->id]) }}">@csrf<input type="hidden" name="status" value="approved"><button class="{{ $btn }}">Approve</button></form>
                    @else
                        <form method="POST" action="{{ route('crm.companies.advance', [$company, $a->id]) }}" class="flex gap-2">@csrf<input type="hidden" name="status" value="disbursed"><input name="ref" placeholder="Payout reference" class="{{ $field }}" style="max-width:12rem"><button class="{{ $btn }}">Mark paid out</button></form>
                    @endif
                    <form method="POST" action="{{ route('crm.companies.advance', [$company, $a->id]) }}" class="flex gap-2">@csrf<input type="hidden" name="status" value="declined"><input name="reason" placeholder="Why (optional)" class="{{ $field }}" style="max-width:12rem"><button class="{{ $btnGhost }}">Decline</button></form>
                </div>
            @endif
        </div>
    @endforeach
</section>
@endif
