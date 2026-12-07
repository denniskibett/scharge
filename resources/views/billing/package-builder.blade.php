{{-- How you pay (PackageController::builder, App\Support\Packages): Jenga Yako (build your own) or Kila Kitu (all-in). KES per unit per month. --}}
@php $b = $builder; @endphp
<script>
function packageBuilder(b) {
  return {
    ...b,
    mode: b.current.mode === 'all_in' ? 'all_in' : 'build',
    type: 0, band: (b.priceList.bands || []).length - 1, manualUnits: b.expected || 10,
    selected: [...(b.current.mode === 'build' ? b.current.modules : b.packages[b.recommended].modules)].filter(m => b.modules[m]),
    fmt(n) { return Math.round(n).toLocaleString('en-KE'); },
    kes(n) { return 'KES ' + this.fmt(n) + (this.currency !== 'KES' && this.fx > 0 ? ' (≈ ' + this.currency + ' ' + this.fmt(n * this.fx) + ')' : ''); },
    unitWord(one) { const u = this.price === null ? this.priceList.types[this.type].unit : 'unit'; return one || this.units() === 1 ? u : u + 's'; },
    basePrice() { return this.price !== null ? this.price : this.priceList.types[this.type].rates[this.band]; },
    units() { return this.inUse + this.vacant > 0 ? this.inUse + this.vacant : (this.manualUnits || 0); },
    // full = every house let (the most they would pay); otherwise vacant houses at the vacant rate.
    used(full) { const u = this.inUse + this.vacant > 0 ? this.inUse : (this.manualUnits || 0); return full ? u + this.vacant : u; },
    vac(full) { return full ? 0 : this.vacant; },
    weighted(full) { return this.used(full) + this.vac(full) * (100 - this.vacantRate) / 100; },
    // Area price with volume rates (in use first, then vacant at half price).
    areaFee(full) {
      const used = this.used(full), all = used + this.vac(full), vol = this.priceList.volume || [[100, 1], [500, 0.85], [1000, 0.75], [null, 0.6]];
      let sum = 0;
      for (let u = 1; u <= all; u++) { let f = 1; for (const [upTo, share] of vol) { if (upTo === null || u <= upTo) { f = share; break; } } sum += this.basePrice() * f * (u <= used ? 1 : (100 - this.vacantRate) / 100); }
      return sum;
    },
    // Free up to N units; a minimum per account above that.
    finish(total) { const n = this.units(); if (n > 0 && n <= (this.priceList.free_units || 0)) return 0; return Math.max(this.priceList.minimum || 0, total); },
    addonPerUnit(key, mods) { const p = this.packages[key]; return mods.filter(m => !p.modules.includes(m)).reduce((s, m) => s + (this.addons[m] || 0), 0); },
    // Single modules: KES per unit, minimum per business per month.
    addonFee(key, mods, full) { const others = mods.filter(m => m !== 'assistant'), per = this.addonPerUnit(key, others); return per > 0 ? Math.max(this.addonMinimum, this.weighted(full) * per) : 0; },
    aiFee(key, mods, full) { return mods.includes('assistant') && !this.packages[key].modules.includes('assistant') ? Math.max(this.aiMinimum, this.weighted(full) * (this.addons.assistant || 10)) : 0; },
    buildFee(key, mods, full) { return this.finish(this.areaFee(full) + this.weighted(full) * this.packages[key].per_unit + this.addonFee(key, mods, full) + this.aiFee(key, mods, full)); },
    allInFee(full) { return this.finish(this.areaFee(full) + this.weighted(full) * this.allInText.per_unit); },
    maxTotal() { if (this.mode === 'all_in') return this.allInFee(true); const b = this.best(); return this.buildFee(b.key, b.addons, true); },
    best() {
      let best = null;
      for (const [key, p] of Object.entries(this.packages)) {
        const missing = this.selected.filter(m => !p.modules.includes(m));
        if (missing.some(m => this.addons[m] === undefined)) continue;
        const f = this.buildFee(key, missing);
        if (!best || f < best.fee) best = { key, addons: missing, fee: f };
      }
      return best || { key: 'white_label', addons: [], fee: this.buildFee('white_label', []) };
    },
    total() { return this.mode === 'all_in' ? this.allInFee() : this.best().fee; },
    nowTotal() {
      if (this.current.mode === 'all_in') return this.allInFee();
      if (this.current.mode === 'build') return this.buildFee(this.current.key, this.current.addons);
      return this.finish(this.areaFee());
    },
    tier() { let name = ''; for (const [price, n] of Object.entries(this.tiers)) { if (Number(price) <= this.basePrice()) name = n; } return name; },
    get nowLabel() {
      if (this.current.mode === 'all_in') return this.allInText.label + ' · everything';
      if (this.current.mode === 'build') return this.packages[this.current.key].label + (this.current.addons.length ? ' + ' + this.current.addons.length + ' module' + (this.current.addons.length > 1 ? 's' : '') : '');
      return 'Every module (nothing chosen yet)';
    },
    choiceLabel() {
      if (this.mode === 'all_in') return this.allInText.label + ' · everything' + (this.tier() ? ' (' + this.tier() + ')' : '');
      const b = this.best(); return this.packages[b.key].label + (b.addons.length ? ' + ' + b.addons.map(m => this.modules[m].label).join(', ') : '');
    },
    changeLine() {
      const d = this.total() - this.nowTotal();
      if (Math.abs(d) < 1) return 'Same as you pay now.';
      return (d > 0 ? '<span class="text-amber-700">KES ' + this.fmt(d) + ' more</span>' : '<span class="text-emerald-700">KES ' + this.fmt(-d) + ' less</span>') + ' a month than now.';
    },
    minimumNote() {
      const n = this.units(); if (n > 0 && n <= (this.priceList.free_units || 0)) return 'Free: up to ' + this.priceList.free_units + ' units cost nothing.';
      const b = this.best(), per = this.addonPerUnit(b.key, b.addons.filter(m => m !== 'assistant'));
      const notes = [];
      if (this.mode === 'build' && per > 0 && this.weighted() * per < this.addonMinimum) notes.push('Single modules have a minimum of KES ' + this.fmt(this.addonMinimum) + ' a month per business.');
      if (n > 100) notes.push('Volume rates applied: 15% off units 101 to 500, 25% off 501 to 1,000, 40% off above 1,000.');
      return notes.join(' ');
    },
    aiLine() {
      if (this.mode === 'all_in' || this.packages[this.best().key].modules.includes('assistant')) return 'AI assistant included.';
      const b = this.best(); if (!b.addons.includes('assistant')) return '';
      return 'AI assistant: KES ' + (this.addons.assistant || 10) + ' per unit, minimum KES ' + this.fmt(this.aiMinimum) + ' a month (KES ' + this.fmt(this.aiFee(b.key, b.addons)) + ' for your units).';
    },
    allInTip() {
      const all = this.allInFee(), b = this.best();
      if (this.mode === 'build' && b.addons.length + (this.packages[b.key].modules.length) >= 10 && all < b.fee) return 'Tip: ' + this.allInText.label + ' gives you everything, AI included, for KES ' + this.fmt(b.fee - all) + ' less.';
      return '';
    },
    inBundles(m) { return Object.values(this.packages).filter(p => p.modules.includes(m)).map(p => p.label).join(', '); },
    nowModules() { return this.current.modules.filter(m => this.modules[m]); },
    wantModules() { return this.mode === 'all_in' ? Object.keys(this.modules) : this.selected; },
    turningOn() { return this.wantModules().filter(m => !this.nowModules().includes(m)); },
    turningOff() { return this.nowModules().filter(m => !this.wantModules().includes(m)); },
    changed() {
      if (!this.current.chosen || this.mode !== this.current.mode) return true;
      if (this.mode === 'all_in') return false;
      const b = this.best(); return b.key !== this.current.key || [...b.addons].sort().join() !== [...this.current.addons].sort().join();
    },
    pick(key) { this.mode = 'build'; this.selected = [...this.packages[key].modules].filter(m => this.modules[m]); },
  };
}
</script>
<div id="package" class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]" x-data="packageBuilder(@js($b))" x-cloak>
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">How you pay for scharge</h3>
      <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">One price per unit per month, paid by M-Pesa. Build only what you need, or take everything. You see the fee for your own units before you change anything, and it applies from your next bill.</p>
    </div>
    <div class="text-right text-sm"><div class="text-gray-500 dark:text-gray-400">Now</div><div class="font-semibold text-gray-800 dark:text-white/90" x-text="nowLabel"></div></div>
  </div>

  <div class="mt-4 inline-flex rounded-xl bg-gray-100 p-1 text-sm dark:bg-gray-900" role="tablist">
    <button type="button" @click="mode = 'build'" :class="mode === 'build' ? 'bg-white shadow-sm dark:bg-gray-800' : ''" class="rounded-lg px-4 py-1.5 font-medium text-gray-800 dark:text-white/90">Jenga Yako · build your own</button>
    <button type="button" @click="mode = 'all_in'" :class="mode === 'all_in' ? 'bg-white shadow-sm dark:bg-gray-800' : ''" class="rounded-lg px-4 py-1.5 font-medium text-gray-800 dark:text-white/90">Kila Kitu · everything</button>
  </div>

  <template x-if="price === null && mode === 'build'">
    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
      <label class="text-sm text-gray-600 dark:text-gray-300">Property type
        <select x-model.number="type" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-2 text-sm dark:border-gray-700 dark:bg-gray-900"><template x-for="(t, i) in priceList.types" :key="i"><option :value="i" x-text="t.name"></option></template></select></label>
      <label class="text-sm text-gray-600 dark:text-gray-300">Area
        <select x-model.number="band" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-2 text-sm dark:border-gray-700 dark:bg-gray-900"><template x-for="(bd, i) in priceList.bands" :key="i"><option :value="i" x-text="bd.name + ' (' + bd.eg.replace('e.g. ', '') + ')'"></option></template></select></label>
      <label class="text-sm text-gray-600 dark:text-gray-300" x-show="inUse + vacant === 0">Units
        <input type="number" min="1" x-model.number="manualUnits" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-2 text-sm dark:border-gray-700 dark:bg-gray-900"></label>
    </div>
  </template>
  <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
    <span x-text="units() + ' ' + unitWord() + (vacant ? ' (' + vacant + ' vacant at half price)' : '')"></span>
    <span x-show="mode === 'build'"> · base <span x-text="'KES ' + fmt(basePrice()) + ' per ' + unitWord(1) + ' a month, Msingi included'"></span><span x-show="price === null"> (from our price list; your account manager confirms it)</span></span>
  </p>

  {{-- Jenga Yako --}}
  <div x-show="mode === 'build'">
    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <template x-for="(p, key) in packages" :key="key">
        <button type="button" @click="pick(key)" class="rounded-xl border p-3 text-left transition" :class="best().key === key && !best().addons.length ? 'border-brand-500 ring-2 ring-brand-500/30' : 'border-gray-200 hover:border-gray-300 dark:border-gray-700'">
          <div class="flex items-center justify-between gap-2">
            <span><span class="font-semibold text-gray-800 dark:text-white/90" x-text="p.label"></span> <span class="text-xs text-gray-500" x-text="p.en"></span></span>
            <span x-show="key === recommended" class="rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-semibold text-brand-600 dark:bg-brand-500/15">For you</span>
          </div>
          <div class="mt-1 text-sm font-medium text-gray-700 dark:text-gray-200" x-text="p.per_unit ? '+ KES ' + p.per_unit + ' per unit' : 'Included in the base'"></div>
          <div class="text-lg font-semibold text-gray-800 dark:text-white/90" x-text="'KES ' + fmt(buildFee(key, []))"></div>
          <div class="text-xs text-gray-500">a month for your units</div>
          <p class="mt-2 text-xs text-gray-600 dark:text-gray-400" x-text="p.blurb"></p>
        </button>
      </template>
    </div>
    <h4 class="mt-5 text-sm font-semibold text-gray-800 dark:text-white/90">Or tick exactly what you need</h4>
    <p class="text-xs text-gray-500 dark:text-gray-400">Always included: <span x-text="core.join(', ')"></span>.</p>
    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
      <template x-for="(m, key) in modules" :key="key">
        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700" :class="selected.includes(key) ? 'bg-gray-50 dark:bg-white/5' : ''">
          <input type="checkbox" class="mt-1 rounded" :value="key" x-model="selected">
          <span class="min-w-0">
            <span class="block text-sm font-medium text-gray-800 dark:text-white/90" x-text="m.label"></span>
            <span class="block text-xs text-gray-500 dark:text-gray-400" x-text="m.blurb"></span>
            <span class="block text-[11px] font-medium text-gray-500" x-text="packages.essentials.modules.includes(key) ? 'In Msingi: no extra charge' : '+ KES ' + addons[key] + ' per unit a month (single modules from KES ' + fmt(addonMinimum) + ') · or in ' + inBundles(key)"></span>
          </span>
        </label>
      </template>
    </div>
  </div>

  {{-- Kila Kitu --}}
  <div x-show="mode === 'all_in'" class="mt-4">
    <div class="rounded-xl border border-brand-500 bg-brand-50/40 p-4 dark:bg-brand-500/10">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <div class="font-semibold text-gray-800 dark:text-white/90"><span x-text="allInText.label"></span> <span class="text-xs font-normal text-gray-500" x-text="tier() ? '· ' + tier() : ''"></span></div>
          <p class="mt-1 text-sm text-gray-600 dark:text-gray-300" x-text="allInText.blurb"></p>
          <p class="mt-1 text-xs text-gray-500" x-text="'Your area price KES ' + fmt(basePrice()) + ' + KES ' + allInText.per_unit + ' = KES ' + fmt(basePrice() + allInText.per_unit) + ' per unit, every module and the AI assistant included.'"></p>
        </div>
        <div class="text-right"><div class="text-lg font-semibold text-gray-800 dark:text-white/90" x-text="'KES ' + fmt(allInFee())"></div><div class="text-xs text-gray-500">a month for your units</div></div>
      </div>
    </div>
    <template x-if="price === null">
      <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <label class="text-sm text-gray-600 dark:text-gray-300">Property type
          <select x-model.number="type" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-2 text-sm dark:border-gray-700 dark:bg-gray-900"><template x-for="(t, i) in priceList.types" :key="i"><option :value="i" x-text="t.name"></option></template></select></label>
        <label class="text-sm text-gray-600 dark:text-gray-300">Area
          <select x-model.number="band" class="mt-1 h-10 w-full rounded-lg border border-gray-300 bg-transparent px-2 text-sm dark:border-gray-700 dark:bg-gray-900"><template x-for="(bd, i) in priceList.bands" :key="i"><option :value="i" x-text="bd.name"></option></template></select></label>
      </div>
    </template>
  </div>

  {{-- Decision --}}
  <div class="mt-5 rounded-xl bg-gray-50 p-4 dark:bg-white/5">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <div class="text-xs uppercase tracking-wide text-gray-500">Your choice</div>
        <div class="text-base font-semibold text-gray-800 dark:text-white/90" x-text="choiceLabel()"></div>
        <div class="text-sm text-gray-600 dark:text-gray-300" x-html="changeLine()"></div>
        <div class="mt-1 text-xs font-medium text-brand-600" x-text="allInTip()"></div>
        <div class="mt-1 text-xs text-gray-600 dark:text-gray-300" x-text="aiLine()"></div>
        <div class="text-xs text-gray-500" x-text="minimumNote()"></div>
      </div>
      <div class="text-right">
        <div class="text-2xl font-semibold text-gray-800 dark:text-white/90" x-text="kes(total())"></div>
        <div class="text-xs text-gray-500" x-text="vacant ? 'a month now, with ' + vacant + ' vacant at half price' : 'a month, from your next bill'"></div>
        <div class="mt-1 text-xs text-gray-600 dark:text-gray-300" x-show="vacant" x-text="'With every house let: KES ' + fmt(maxTotal()) + ' a month (the most you would pay)'"></div>
      </div>
    </div>
    <ul class="mt-3 space-y-1 text-xs">
      <template x-for="m in turningOn()" :key="'on' + m"><li class="text-emerald-700 dark:text-emerald-400" x-text="'+ ' + modules[m].label + ' switches on now'"></li></template>
      <template x-for="m in turningOff()" :key="'off' + m"><li class="text-red-700 dark:text-red-400" x-text="'− ' + modules[m].label + ' switches off: its pages close for your team (your data is kept)'"></li></template>
    </ul>
    <form method="POST" action="{{ route('billing.package') }}" class="mt-4" @submit="if (turningOff().length && !confirm('Switch off ' + turningOff().map(m => modules[m].label).join(', ') + '? Your data is kept and you can switch back any time.')) $event.preventDefault()">
      @csrf
      <input type="hidden" name="mode" :value="mode">
      <template x-for="m in selected" :key="'h' + m"><input type="hidden" name="modules[]" :value="m"></template>
      <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600 disabled:opacity-50" :disabled="!changed()">Save how I pay</button>
      <span class="ml-2 text-xs text-gray-500" x-show="!changed()">No change yet.</span>
    </form>
    <p class="mt-3 text-[11px] text-gray-500" x-show="currency !== 'KES'" x-text="'Bills are in KES. ' + currency + ' amounts are shown for guidance at today\'s rate.'"></p>
  </div>
</div>
