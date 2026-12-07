{{-- CRM › Campaigns: win-rate windows (App\Modules\CRM\Support\WinRateWindows). When prospects really respond, which send
     times win, and which property types win. The filters are tab lines (data-spa-tabs), so a click swaps only this card
     (data-spa-region) in the background; without JavaScript they are plain links.
     Data: $windows, $windowFilters ['segment' => ?string, 'days' => int, 'kind' => string], $filter (the email list's status tab, kept). --}}
@php
    use App\Modules\CRM\Support\WinRateWindows as W;
    $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $cols = array_merge(W::HOURS, ['night']);
    $hourLabel = fn ($c) => $c === 'night' ? 'Night' : (($c % 12 ?: 12).($c < 12 ? 'a' : 'p'));
    // Shades 0..4: Tailwind needs whole class names, never built ones.
    $shade = [
        0 => 'bg-gray-50 text-gray-300 dark:bg-white/[0.03] dark:text-gray-600',
        1 => 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-200',
        2 => 'bg-brand-200 text-brand-800 dark:bg-brand-800 dark:text-brand-100',
        3 => 'bg-brand-400 text-white dark:bg-brand-600 dark:text-white',
        4 => 'bg-brand-600 text-white dark:bg-brand-400 dark:text-gray-900',
    ];
    $t = $windows['totals'];
    $url = fn (array $change) => route('crm.campaigns.index', array_filter(array_merge(
        ['status' => $filter ?? null, 'segment' => $windowFilters['segment'], 'days' => $windowFilters['days'] === 90 ? null : $windowFilters['days'], 'kind' => $windowFilters['kind'] === 'all' ? null : $windowFilters['kind']],
        $change,
    ), fn ($v) => $v !== null && $v !== '')).'#win-rate-windows';
    $filterRows = [
        ['Property type', ['' => 'All types'] + W::segments(), (string) $windowFilters['segment'], 'segment'],
        ['Period', W::PERIODS, (string) $windowFilters['days'], 'days'],
        ['Response', W::KINDS, $windowFilters['kind'], 'kind'],
    ];
    $sendBest = $windows['sendWindows']['best'];
@endphp
<section id="win-rate-windows" data-spa-region="win-rate-windows" class="mb-6 overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/[0.03]">
    <div class="border-b border-gray-200 px-4 py-4 dark:border-gray-800 sm:px-5">
        <h3 class="text-lg font-semibold text-gray-900 dark:text-white/90">Win-rate windows</h3>
        <p class="text-sm text-gray-500 dark:text-gray-400">When prospects really respond, and which send times and property types win. Nairobi time; mail scanners and Apple Mail's background fetches are left out.</p>
        <div class="mt-3 space-y-2">
            @foreach ($filterRows as [$label, $options, $current, $param])
                <div class="flex items-center gap-2">
                    <span class="w-24 shrink-0 text-xs font-medium text-gray-500 dark:text-gray-400">{{ $label }}</span>
                    <nav class="flex min-w-0 gap-1 overflow-x-auto rounded-lg bg-gray-100 p-1 dark:bg-gray-900" data-spa-tabs aria-label="{{ $label }}">
                        @foreach ($options as $value => $text)
                            @php($on = (string) $value === $current)
                            <a href="{{ $url([$param => $value === '' || ($param === 'days' && $value === 90) || ($param === 'kind' && $value === 'all') ? null : $value]) }}" @if ($on) aria-current="page" @endif
                               @class(['whitespace-nowrap rounded-md px-2.5 py-1 text-xs font-medium transition',
                                   'bg-white text-gray-900 shadow-theme-xs dark:bg-gray-800 dark:text-white' => $on,
                                   'text-gray-500 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white' => ! $on])>{{ $text }}</a>
                        @endforeach
                    </nav>
                </div>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 border-b border-gray-200 px-4 py-4 dark:border-gray-800 sm:grid-cols-4 sm:px-5">
        @foreach ([
            ['Delivered', number_format($t['delivered']), number_format($t['sent'] - $t['delivered']).' bounced'],
            ['Won', number_format($t['won']), ($t['delivered'] ? round($t['won'] / $t['delivered'] * 100, 1) : 0).'% visited the demo form, booked or replied'],
            ['Best time to send', W::label($sendBest) ?? 'Not enough data', $sendBest ? $sendBest['value'].'% won, '.$sendBest['n'].' sent' : 'needs '.W::MIN_SENT.'+ emails in one slot'],
            ['They respond most', W::label($windows['responses']['best']) ?? 'No responses yet', ($t['events']['reply'] ?? 0).' replies · '.($t['events']['demo'] ?? 0).' demos · '.($t['events']['click'] ?? 0).' form visits'],
        ] as [$label, $value, $note])
            <div class="min-w-0">
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</p>
                <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-white/90">{{ $value }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $note }}</p>
            </div>
        @endforeach
    </div>

    <div class="grid gap-6 px-4 py-5 sm:px-5 xl:grid-cols-2">
        @foreach ([
            ['When they respond', W::KINDS[$windowFilters['kind']].' by the hour they happened', $windows['responses'], false],
            ['When we sent, and how often it won', 'Share of delivered emails sent in each slot whose company visited the demo form, booked or replied within '.W::WIN_DAYS.' days', $windows['sendWindows'], true],
        ] as [$title, $help, $grid, $rates])
            <div class="min-w-0">
                <h4 class="text-base font-semibold text-gray-900 dark:text-white/90">{{ $title }}</h4>
                <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">{{ $help }}</p>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[520px] border-separate border-spacing-0.5 text-center text-xs tabular-nums">
                        <thead><tr><th class="w-10"></th>@foreach ($cols as $c)<th class="pb-1 font-medium text-gray-500 dark:text-gray-400">{{ $hourLabel($c) }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($days as $i => $day)
                                <tr>
                                    <th class="pr-1 text-left font-medium text-gray-500 dark:text-gray-400">{{ $day }}</th>
                                    @foreach ($cols as $c)
                                        @php($cell = $grid['cells'][$i + 1][$c] ?? null)
                                        @php($value = $cell['value'] ?? 0)
                                        <td class="h-8 rounded {{ $shade[W::level((float) $value, (float) $grid['max'])] }}"
                                            title="{{ $day }} {{ $hourLabel($c) }}: {{ $rates ? ($cell ? $value.'% of '.$cell['n'].' sent' : 'nothing sent') : $value.' '.\Illuminate\Support\Str::plural('response', (int) $value) }}">{{ $cell ? ($rates ? round($value).'%' : $value) : '' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    </div>

    <div class="border-t border-gray-200 dark:border-gray-800">
        <h4 class="px-4 pt-4 text-base font-semibold text-gray-900 dark:text-white/90 sm:px-5">Property types that win</h4>
        @if ($windows['segments']->isEmpty())
            <p class="px-4 pb-5 pt-2 text-sm text-gray-500 dark:text-gray-400 sm:px-5">Nothing sent in this period.</p>
        @else
            <div class="overflow-x-auto">
                <table class="mt-2 min-w-full text-left text-sm">
                    <thead class="border-b border-gray-200 dark:border-gray-800"><tr class="text-xs font-medium text-gray-500 dark:text-gray-400">
                        <th class="px-4 py-3 sm:px-5">Property type</th><th class="px-4 py-3 text-right">Win rate</th>
                        <th class="hidden px-4 py-3 text-right sm:table-cell">Sent</th><th class="hidden px-4 py-3 text-right md:table-cell">Bounced</th>
                        <th class="hidden px-4 py-3 text-right md:table-cell">Replies</th><th class="hidden px-4 py-3 text-right md:table-cell">Demos</th>
                        <th class="hidden px-4 py-3 lg:table-cell">They respond</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($windows['segments'] as $row)
                            <tr>
                                <td class="px-4 py-3 sm:px-5">
                                    <span class="font-medium text-gray-900 dark:text-white/90">{{ $row['name'] }}</span>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 sm:hidden">{{ $row['sent'] }} sent · {{ $row['bounce_rate'] }}% bounced</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400 lg:hidden">{{ W::label($row['best']) ?? 'No responses yet' }}</p>
                                </td>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums text-gray-900 dark:text-white/90">{{ $row['win_rate'] }}%<p class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ $row['won'] }} won</p></td>
                                <td class="hidden px-4 py-3 text-right tabular-nums text-gray-700 dark:text-gray-300 sm:table-cell">{{ number_format($row['sent']) }}</td>
                                <td @class(['hidden px-4 py-3 text-right tabular-nums md:table-cell', 'text-error-600 dark:text-error-400' => $row['bounce_rate'] >= 10, 'text-gray-700 dark:text-gray-300' => $row['bounce_rate'] < 10])>{{ $row['bounce_rate'] }}%</td>
                                <td class="hidden px-4 py-3 text-right tabular-nums text-gray-700 dark:text-gray-300 md:table-cell">{{ $row['replies'] }}</td>
                                <td class="hidden px-4 py-3 text-right tabular-nums text-gray-700 dark:text-gray-300 md:table-cell">{{ $row['demos'] }}</td>
                                <td class="hidden px-4 py-3 text-gray-600 dark:text-gray-400 lg:table-cell">{{ W::label($row['best']) ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
