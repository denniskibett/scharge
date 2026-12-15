{{-- The top of every dashboard (App\Support\DashboardHero): title, headline card, ring, small stat, 7-day bars, activity. --}}
@php
    $hero = $hero ?? \App\Support\DashboardHero::for(auth()->user());
    $card = 'rounded-[28px] bg-white p-6 shadow-[0_1px_2px_rgba(16,24,40,0.04),0_8px_24px_-12px_rgba(16,24,40,0.12)] dark:bg-white/[0.04] dark:shadow-none';
    $muted = 'text-gray-500 dark:text-gray-400';
    $ink = 'text-gray-900 dark:text-white';
    // scharge red, or a white-label client's own colour (App\Http\Middleware\ApplyBrand shares $brand).
    $accent = (isset($brand) && $brand && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $brand->primary_color)) ? $brand->primary_color : '#DC2626';
    $deep = sprintf('#%02x%02x%02x', ...array_map(fn ($c) => (int) round($c * 0.7), sscanf($accent, '#%02x%02x%02x')));
    $grad = "background: linear-gradient(135deg, {$accent}, {$deep})";
    $palette = ['#1A1214', $accent, '#F2B33D', '#0F766E', '#CDBFC2'];
    // Smooth line through the points (Catmull-Rom as cubic Béziers), in a w × h box.
    $spark = function (array $vals, int $w = 320, int $h = 70, float $pad = 6): string {
        $n = count($vals);
        if ($n < 2) { return ''; }
        $max = max($vals) ?: 1; $min = min($vals);
        $span = ($max - $min) ?: 1;
        $pts = [];
        foreach (array_values($vals) as $i => $v) {
            $pts[] = [$pad + $i * ($w - 2 * $pad) / ($n - 1), $h - $pad - (($v - $min) / $span) * ($h - 2 * $pad)];
        }
        $d = sprintf('M%.1f,%.1f', $pts[0][0], $pts[0][1]);
        for ($i = 0; $i < $n - 1; $i++) {
            $p0 = $pts[max(0, $i - 1)]; $p1 = $pts[$i]; $p2 = $pts[$i + 1]; $p3 = $pts[min($n - 1, $i + 2)];
            $d .= sprintf(' C%.1f,%.1f %.1f,%.1f %.1f,%.1f', $p1[0] + ($p2[0] - $p0[0]) / 6, $p1[1] + ($p2[1] - $p0[1]) / 6, $p2[0] - ($p3[0] - $p1[0]) / 6, $p2[1] - ($p3[1] - $p1[1]) / 6, $p2[0], $p2[1]);
        }
        return $d;
    };
    $kpi = $hero['kpi']; $ring = $hero['ring']; $mini = $hero['mini']; $bars = $hero['bars']; $tabs = array_values(array_filter($hero['tabs'] ?? [], fn ($t) => ! empty($t['rows'])));
@endphp
<section class="mb-8" aria-label="Overview">
    {{-- Title row --}}
    <div class="mb-6 flex flex-wrap items-center gap-3">
        <h1 class="mr-2 text-3xl font-semibold tracking-tight {{ $ink }} sm:text-4xl">{{ $hero['title'] }}</h1>
        <span class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm dark:bg-white/[0.06] dark:text-gray-200">
            <span class="flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-bold text-white" style="{{ $grad }}">{{ mb_strtoupper(mb_substr($hero['context'], 0, 1)) }}</span>{{ \Illuminate\Support\Str::limit($hero['context'], 40) }}
        </span>
        <span class="text-sm {{ $muted }}">{{ now('Africa/Nairobi')->format('l, j F') }}</span>
        @if ($hero['action'])
            <a href="{{ $hero['action']['url'] }}" class="ml-auto inline-flex items-center rounded-full bg-sc-ink px-6 py-3 text-sm font-semibold text-white hover:bg-black dark:bg-white dark:text-sc-ink">{{ $hero['action']['label'] }}</a>
        @endif
    </div>

    @if ($kpi)
    <div class="grid gap-5 lg:grid-cols-12">
        <div class="space-y-5 lg:col-span-8">
            <div class="grid gap-5 md:grid-cols-2">
                {{-- Headline card --}}
                <div class="relative flex flex-col overflow-hidden rounded-[28px] p-7 text-white shadow-[0_18px_40px_-18px_rgba(153,27,27,0.55)]" style="{{ $grad }}">
                    <div class="flex items-start justify-between"><span class="text-[15px] font-medium text-white/90">{{ $kpi['label'] }}</span>
                        @isset($kpi['delta'])<span class="rounded-full bg-white/20 px-2.5 py-1 text-xs font-semibold">{{ $kpi['delta'] >= 0 ? '↑' : '↓' }} {{ abs($kpi['delta']) }}% vs last week</span>@endisset</div>
                    <div class="mt-3 text-4xl font-bold tracking-tight sm:text-[2.6rem]">{{ $kpi['value'] }}</div>
                    <svg viewBox="0 0 320 70" class="mt-4 h-16 w-full" preserveAspectRatio="none" aria-hidden="true">
                        <path d="{{ $spark($kpi['series']) }}" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/>
                    </svg>
                    <div class="mt-auto grid grid-cols-3 pt-5">
                        @foreach ($kpi['splits'] as $i => $s)
                            <div class="{{ $i ? 'border-l border-dashed border-white/40 pl-4' : '' }}"><div class="text-[13px] text-white/80">{{ $s['label'] }}</div><div class="mt-1 text-xl font-bold">{{ $s['value'] }}</div></div>
                        @endforeach
                    </div>
                </div>
                {{-- Ring card --}}
                @if ($ring)
                @php $segs = array_values(array_filter($ring['segments'], fn ($s) => $s['value'] > 0)); $sum = array_sum(array_column($segs, 'value')) ?: 1; $C = 2 * M_PI * 64; $off = 0; @endphp
                <div class="{{ $card }} flex flex-col">
                    <span class="text-[15px] font-medium {{ $ink }}">{{ $ring['label'] }}</span>
                    <div class="mt-3 flex flex-1 items-center justify-between gap-4">
                        <div class="space-y-4">
                            <div class="text-4xl font-bold tracking-tight {{ $ink }}">{{ $ring['value'] }}</div>
                            @foreach (array_slice($ring['segments'], 0, 4) as $i => $s)
                                <div><div class="flex items-center gap-2 text-xs {{ $muted }}"><span class="h-2.5 w-2.5 rounded-full" style="background: {{ $palette[$i % 5] }}"></span>{{ $s['label'] }}</div>
                                    <div class="text-lg font-semibold {{ $ink }}">{{ is_float($s['value']) ? number_format($s['value']) : $s['value'] }}</div></div>
                            @endforeach
                        </div>
                        <svg viewBox="0 0 160 160" class="h-36 w-36 shrink-0 -rotate-90 sm:h-40 sm:w-40" aria-hidden="true">
                            <circle cx="80" cy="80" r="64" fill="none" stroke="currentColor" class="text-gray-100 dark:text-white/10" stroke-width="16"/>
                            @foreach ($segs as $s)
                                @php $len = $C * $s['value'] / $sum; $i = array_search($s['label'], array_column($ring['segments'], 'label')); @endphp
                                <circle cx="80" cy="80" r="64" fill="none" stroke="{{ $palette[$i % 5] }}" stroke-width="16" stroke-linecap="round"
                                        stroke-dasharray="{{ max(0, $len - 6) }} {{ $C }}" stroke-dashoffset="{{ -$off }}"/>
                                @php $off += $len; @endphp
                            @endforeach
                        </svg>
                    </div>
                </div>
                @endif
            </div>

            {{-- Activity --}}
            @if ($tabs)
            <div x-data="{ tab: 0 }">
                <div class="mb-3 flex gap-6 border-b border-gray-200 dark:border-gray-800" role="tablist">
                    @foreach ($tabs as $i => $t)
                        <button type="button" role="tab" @click="tab = {{ $i }}" :class="tab === {{ $i }} ? 'border-sc-red text-sc-ink dark:text-white' : 'border-transparent text-gray-400 hover:text-sc-ink'" class="-mb-px border-b-2 px-1 pb-3 text-[15px] font-medium">{{ $t['label'] }}</button>
                    @endforeach
                </div>
                @foreach ($tabs as $i => $t)
                    <div class="space-y-2.5" x-show="tab === {{ $i }}" @if ($i) x-cloak @endif>
                        @foreach ($t['rows'] as $r)
                            <a @if ($r['url']) href="{{ $r['url'] }}" @endif class="flex items-center gap-4 rounded-2xl bg-white px-4 py-3 shadow-[0_1px_2px_rgba(16,24,40,0.04)] transition hover:shadow-md dark:bg-white/[0.04]">
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-sm font-bold text-white" style="{{ $grad }}">{{ mb_strtoupper(mb_substr($r['title'], 0, 1)) }}</span>
                                <span class="min-w-0 flex-1"><span class="block truncate text-[15px] font-medium {{ $ink }}">{{ $r['title'] }}</span><span class="block truncate text-xs {{ $muted }}">{{ $r['sub'] }}</span></span>
                                <span class="hidden truncate text-sm font-medium text-gray-700 dark:text-gray-300 sm:block sm:w-40">{{ $r['tag'] }}</span>
                                @if ($r['value'])<span class="rounded-full bg-sc-ink px-3 py-1 text-xs font-semibold text-white dark:bg-white dark:text-sc-ink">{{ $r['value'] }}</span>@endif
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </div>
            @endif
        </div>

        <div class="space-y-5 lg:col-span-4">
            {{-- Small stat --}}
            @if ($mini)
            <a @if ($mini['url']) href="{{ $mini['url'] }}" @endif class="{{ $card }} flex items-center gap-5 !p-4">
                <span class="flex h-24 w-24 shrink-0 flex-col items-center justify-center rounded-3xl bg-sc-blush text-center dark:bg-sc-red/20">
                    <span class="px-1 text-xl font-bold leading-tight text-gray-900 dark:text-white">{{ $mini['value'] }}</span>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-[15px] font-medium {{ $ink }}">{{ $mini['label'] }}</span>
                    <span class="mt-3 block h-3 rounded-full bg-gray-100 dark:bg-white/10"><span class="block h-3 rounded-full" style="{{ $grad }}; width: {{ max(4, min(100, $mini['progress'])) }}%"></span></span>
                    @if ($mini['note'])<span class="mt-2 block text-xs {{ $muted }}">{{ $mini['note'] }}</span>@endif
                </span>
            </a>
            @endif
            {{-- 7-day bars --}}
            @if ($bars)
            @php $bmax = max($bars['values'] ?: [0]) ?: 1; @endphp
            <div class="{{ $card }}">
                <span class="text-[15px] font-medium {{ $ink }}">{{ $bars['title'] }}</span>
                <div class="relative mt-5 flex h-48 items-end justify-between gap-2">
                    @foreach ($bars['values'] as $i => $v)
                        @php $hi = $i === $bars['highlight']; $pct = max(12, $v / $bmax * 100); @endphp
                        <div class="flex h-full flex-1 flex-col items-center justify-end gap-2" title="{{ is_float($v) ? number_format($v) : $v }}">
                            <div class="relative w-full max-w-[22px] rounded-full {{ $hi ? '' : 'bg-gray-200 dark:bg-white/10' }}" style="height: {{ $pct }}%;{{ $hi ? ' '.$grad : '' }}">
                                @if ($hi)<span class="absolute -top-0.5 left-1/2 flex h-5 w-5 -translate-x-1/2 items-center justify-center rounded-full bg-sc-deep text-[10px] text-white ring-2 ring-white dark:ring-gray-900">★</span>@endif
                            </div>
                        </div>
                    @endforeach
                    <svg viewBox="0 0 320 70" class="pointer-events-none absolute inset-x-0 bottom-10 h-16 w-full" preserveAspectRatio="none" aria-hidden="true">
                        <path d="{{ $spark($bars['values']) }}" fill="none" stroke="#1A1214" class="dark:stroke-white" stroke-width="1.6" opacity=".7"/>
                    </svg>
                </div>
                <div class="mt-2 flex justify-between text-xs {{ $muted }}">@foreach ($bars['labels'] as $l)<span class="flex-1 text-center">{{ $l }}</span>@endforeach</div>
                @if (! empty($bars['footer']))
                    <div class="mt-5 flex items-center gap-4 border-t border-gray-100 pt-4 dark:border-gray-800">
                        <span class="flex h-11 w-11 items-center justify-center rounded-full bg-sc-blush text-sc-red dark:bg-sc-red/20 dark:text-white"><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M9 4h6a1 1 0 0 1 1 1v1h2a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h2V5a1 1 0 0 1 1-1Z"/><path d="M9 12l2 2 4-4"/></svg></span>
                        <span class="flex-1"><span class="block text-[15px] font-medium {{ $ink }}">{{ $bars['footer']['label'] }}</span><span class="block text-xs {{ $muted }}">{{ $bars['footer']['sub'] }}</span></span>
                        <span class="text-2xl font-semibold {{ $ink }}">{{ $bars['footer']['value'] }}</span>
                    </div>
                @endif
            </div>
            @endif
        </div>
    </div>
    @endif
</section>
