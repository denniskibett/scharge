{{-- OPS board (App\Support\SysadminBoard::ops): the current state of every client's properties. --}}
@php
    $card = 'rounded-3xl bg-white p-6 shadow-[0_1px_2px_rgba(26,18,20,0.04),0_8px_24px_-12px_rgba(26,18,20,0.12)] dark:bg-white/[0.04] dark:shadow-none';
    $h = 'text-base font-semibold text-sc-ink dark:text-white/90';
    $t = $ops['totals'];
    $kes = fn ($v) => 'KES '.number_format((float) $v);
    $tile = fn ($label, $value, $sub = null) => '<div class="rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(26,18,20,0.04),0_6px_18px_-12px_rgba(26,18,20,0.14)] transition hover:shadow-md dark:bg-white/[0.04] dark:shadow-none"><div class="text-xs text-gray-500">'.e($label).'</div><div class="mt-1 text-2xl font-bold text-sc-ink dark:text-white/90">'.e($value).'</div>'.($sub ? '<div class="mt-0.5 text-xs text-gray-500">'.e($sub).'</div>' : '').'</div>';
@endphp
<div class="space-y-6">
    <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        {!! $tile('Clients', $t['clients'], $t['properties'].' properties'.(! empty($t['prepared']) ? ' · '.$t['prepared'].' accounts ready, not live' : '')) !!}
        {!! $tile('Units', number_format($t['units']), $t['occupancy'].'% let') !!}
        {!! $tile('Vacant', number_format($t['vacant'])) !!}
        {!! $tile('Collected this month', $kes($t['collected_month'])) !!}
        {!! $tile('Tenant arrears', $kes($t['arrears'])) !!}
        {!! $tile('Owed to scharge', $kes($t['scharge_due']), $t['repairs_open'].' repairs open') !!}
    </div>

    @if ($ops['alerts'])
    <section class="{{ $card }}">
        <h2 class="{{ $h }}">Needs attention</h2>
        <ul class="mt-2 space-y-1 text-sm">
            @foreach ($ops['alerts'] as $a)
                <li><a href="{{ $a['url'] }}" class="hover:underline {{ ['bad' => 'font-medium text-sc-red', 'warn' => 'text-sc-warn-ink', 'info' => 'text-gray-600 dark:text-gray-300'][$a['level']] ?? '' }}">• {{ $a['text'] }}</a></li>
            @endforeach
        </ul>
    </section>
    @endif

    @if (! empty($ops['prepared']))
    <section class="{{ $card }}">
        <h2 class="{{ $h }}">Accounts set up ahead (not clients yet)</h2>
        <p class="mt-1 text-xs text-gray-500">Prepared from the map so they only add units. They count as clients once they add their first unit.</p>
        <p class="mt-2 text-sm">@foreach ($ops['prepared'] as $p)<a href="{{ route('crm.companies.show', $p['id']) }}" class="mr-3 inline-block hover:text-sc-red">{{ $p['name'] }} <span class="text-xs text-gray-500">({{ $p['properties'] }} properties)</span></a>@endforeach</p>
    </section>
    @endif

    <section class="{{ $card }}">
        <h2 class="{{ $h }}">Every client's properties</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-[11px] uppercase tracking-wide text-gray-400"><tr>
                    <th class="py-2 pr-3">Client</th><th class="py-2 pr-3">Units</th><th class="py-2 pr-3">Let</th><th class="py-2 pr-3">Collected (month)</th><th class="py-2 pr-3">Arrears</th>
                    <th class="py-2 pr-3">Last tenant bills</th><th class="py-2 pr-3">Last water reading</th><th class="py-2 pr-3">Repairs</th><th class="py-2 pr-3">Money</th><th class="py-2 pr-3">Owes scharge</th></tr></thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($ops['clients'] as $c)
                    <tr>
                        <td class="py-2 pr-3"><a href="{{ route('admin.companies.show', $c['id']) }}" class="font-medium text-gray-800 hover:text-sc-red dark:text-white/90">{{ $c['name'] }}</a><div class="text-xs text-gray-500">{{ $c['properties'] }} propert{{ $c['properties'] == 1 ? 'y' : 'ies' }}</div></td>
                        <td class="py-2 pr-3">{{ number_format($c['units']) }}</td>
                        <td class="py-2 pr-3">{{ $c['occupancy'] }}%<div class="text-xs text-gray-500">{{ $c['vacant'] }} vacant</div></td>
                        <td class="py-2 pr-3">{{ $kes($c['collected_month']) }}</td>
                        <td class="py-2 pr-3 {{ $c['arrears'] > 0 ? 'text-sc-red' : '' }}">{{ $kes($c['arrears']) }}</td>
                        <td class="py-2 pr-3 {{ $c['stale'] && $c['units'] ? 'text-sc-red' : '' }}">{{ $c['last_invoice_month'] ?? 'None' }}</td>
                        <td class="py-2 pr-3">{{ $c['last_reading'] ?? '—' }}</td>
                        <td class="py-2 pr-3">{{ $c['repairs_open'] }}</td>
                        <td class="py-2 pr-3 whitespace-nowrap">{{ $c['money'] }}</td>
                        <td class="py-2 pr-3 {{ $c['scharge_due'] > 0 ? 'font-medium' : 'text-gray-400' }}">{{ $c['scharge_due'] > 0 ? $kes($c['scharge_due']) : '—' }}@if ($c['scharge_due_date'])<div class="text-xs text-gray-500">due {{ \Illuminate\Support\Carbon::parse($c['scharge_due_date'])->format('j M') }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="py-4 text-center text-gray-500">No clients yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <p class="mt-3 text-xs text-gray-500"><a class="font-medium text-sc-red hover:text-sc-deep" href="{{ route('system.money') }}">Money settings</a> · how each client pays, on cash, payout destinations, rent advances.</p>
    </section>

    @php
        $props = \Illuminate\Support\Facades\DB::table('properties')->leftJoin('companies', 'companies.id', '=', 'properties.company_id')
            ->select('properties.id', 'properties.name', 'properties.company_id', 'companies.name as company')
            ->selectSub(fn ($q) => $q->from('units')->whereColumn('units.property_id', 'properties.id')->selectRaw('count(*)'), 'units')
            ->selectSub(fn ($q) => $q->from('units')->whereColumn('units.property_id', 'properties.id')->where('status', 'occupied')->selectRaw('count(*)'), 'occupied')
            ->orderByDesc('units')->limit(15)->get();
        $unpaid = \Illuminate\Support\Facades\DB::table('invoices')->leftJoin('companies', 'companies.id', '=', 'invoices.company_id')
            ->leftJoin('properties', 'properties.id', '=', 'invoices.property_id')
            ->where('invoices.status', '!=', 'paid')->whereRaw('invoices.total_amount > invoices.total_paid')
            ->orderByDesc('invoices.billing_month')->limit(15)
            ->get(['invoices.id', 'invoices.billing_month', 'invoices.total_amount', 'invoices.total_paid', 'invoices.status', 'companies.name as company', 'properties.name as property']);
    @endphp
    <div class="grid gap-6 xl:grid-cols-2">
        <section class="{{ $card }}">
            <div class="flex items-center justify-between"><h2 class="{{ $h }}">Properties</h2><a href="{{ route('properties.index') }}" class="text-xs font-medium text-sc-red hover:text-sc-deep">All properties</a></div>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-[11px] uppercase tracking-wide text-gray-400"><tr><th class="py-2 pr-3">Property</th><th class="py-2 pr-3">Client</th><th class="py-2 pr-3">Units</th><th class="py-2 pr-3">Let</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($props as $p)
                        <tr><td class="py-2 pr-3"><a class="font-medium hover:text-sc-red" href="{{ route('properties.show', $p->id) }}">{{ $p->name }}</a></td><td class="py-2 pr-3 text-gray-600 dark:text-gray-300">{{ $p->company ?? '—' }}</td>
                            <td class="py-2 pr-3">{{ number_format($p->units) }}</td><td class="py-2 pr-3">{{ $p->units ? round($p->occupied / $p->units * 100) : 0 }}%</td></tr>
                    @empty
                        <tr><td colspan="4" class="py-3 text-gray-500">No properties yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="{{ $card }}">
            <div class="flex items-center justify-between"><h2 class="{{ $h }}">Unpaid tenant bills</h2><a href="{{ route('invoices.index') }}" class="text-xs font-medium text-sc-red hover:text-sc-deep">All bills</a></div>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-[11px] uppercase tracking-wide text-gray-400"><tr><th class="py-2 pr-3">Bill</th><th class="py-2 pr-3">Client · property</th><th class="py-2 pr-3">Month</th><th class="py-2 pr-3">Owed</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($unpaid as $i)
                        <tr><td class="py-2 pr-3"><a class="font-medium hover:text-sc-red" href="{{ route('invoices.show', $i->id) }}">#{{ $i->id }}</a></td>
                            <td class="py-2 pr-3 text-gray-600 dark:text-gray-300">{{ $i->company ?? '—' }}@if ($i->property) · {{ $i->property }}@endif</td>
                            <td class="py-2 pr-3">{{ $i->billing_month ? \Illuminate\Support\Carbon::parse($i->billing_month)->format('M Y') : '—' }}</td>
                            <td class="py-2 pr-3 text-sc-red">{{ $kes($i->total_amount - $i->total_paid) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="py-3 text-gray-500">Every tenant bill is paid.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
