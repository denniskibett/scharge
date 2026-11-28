{{-- How you pay (PackageController::builder, App\Support\Packages): Jenga Yako (build your own) or Kila Kitu (all-in). KES per unit per month. --}}
@php $b = $builder; @endphp
<script>
function packageBuilder(b) {
  return {
    ...b,
    mode: b.current.mode === 'all_in' ? 'all_in' : 'build',
    planId: b.current.plan_id || Number(Object.keys(b.allIn)[0] || 0),
    type: 0, band: 3, manualUnits: b.expected || 10,
    selected: [...(b.current.mode === 'build' ? b.current.modules : b.packages[b.recommended].modules)].filter(m => b.modules[m]),
    fmt(n) { return Math.round(n).toLocaleString('en-KE'); },
    kes(n) { return 'KES ' + this.fmt(n) + (this.currency !== 'KES' && this.fx > 0 ? ' (≈ ' + this.currency + ' ' + this.fmt(n * this.fx) + ')' : ''); },
    unitWord(one) { const u = this.price === null ? this.priceList.types[this.type].unit : 'unit'; return one || this.units() === 1 ? u : u + 's'; },
    basePrice() { return this.price !== null ? this.price : this.priceList.types[this.type].rates[this.band]; },
    units() { return this.inUse + this.vacant > 0 ? this.inUse + this.vacant : (this.manualUnits || 0); },
    used() { return this.inUse + this.vacant > 0 ? this.inUse : (this.manualUnits || 0); },
    // Vacant units pay the vacant rate on everything per unit.
    fee(perUnit) { return this.used() * perUnit + this.vacant * perUnit * (100 - this.vacantRate) / 100; },
    extra(key, mods) { const p = this.packages[key]; return p.per_unit + mods.filter(m => !p.modules.includes(m)).reduce((s, m) => s + (this.addons[m] || 0), 0); },
    best() {
      let best = null;
      for (const [key, p] of Object.entries(this.packages)) {
        const missing = this.selected.filter(m => !p.modules.includes(m));
        if (missing.some(m => this.addons[m] === undefined)) continue;
        const x = this.extra(key, missing);
        if (!best || x < best.extra) best = { key, addons: missing, extra: x };
      }
      return best || { key: 'white_label', addons: [], extra: this.packages.white_label.per_unit };
    },
    perUnit() { return this.mode === 'all_in' ? (this.allIn[this.planId]?.per_unit || 0) : this.basePrice() + this.best().extra; },
    total() { return this.fee(this.perUnit()); },
    nowPerUnit() { return this.current.mode === 'all_in' ? this.current.plan.per_unit : this.basePrice() + (this.current.mode === 'build' ? this.current.extra : 0); },
    nowTotal() { return this.fee(this.nowPerUnit()); },
    get nowLabel() {
      if (this.current.mode === 'all_in') return this.allInText.label + ' · ' + this.current.plan.name;
      if (this.current.mode === 'build') return this.packages[this.current.key].label + (this.current.addons.length ? ' + ' + this.current.addons.length + ' module' + (this.current.addons.length > 1 ? 's' : '') : '');
      return 'Every module (nothing chosen yet)';
    },
    choiceLabel() {
      if (this.mode === 'all_in') return this.allInText.label + ' · ' + (this.allIn[this.planId]?.name || '');
      const b = this.best(); return this.packages[b.key].label + (b.addons.length ? ' + ' + b.addons.map(m => this.modules[m].label).join(', ') : '');
    },
    changeLine() {
      const d = this.total() - this.nowTotal();
      if (Math.abs(d) < 1) return 'Same as you pay now.';
      return (d > 0 ? '<span class="text-amber-700">KES ' + this.fmt(d) + ' more</span>' : '<span class="text-emerald-700">KES ' + this.fmt(-d) + ' less</span>') + ' a month than now.';
    },
    allInTip() {
      // Is Kila Kitu or Jenga Yako cheaper for this client?
      const build = this.fee(this.basePrice() + this.best().extra), all = this.fee(this.allIn[this.planId]?.per_unit || 0);
      if (!all) return '';
      return this.mode === 'build' && all < build ? 'Tip: ' + this.allInText.label + ' (' + this.allIn[this.planId].name + ') gives you everything for KES ' + this.fmt(build - all) + ' less.'
           : (this.mode === 'all_in' && build < all ? 'Tip: building only what you need (' + this.packages[this.best().key].label + ') would save KES ' + this.fmt(all - build) + ' a month.' : '');
    },
    inBundles(m) { return Object.values(this.packages).filter(p => p.modules.includes(m)).map(p => p.label).join(', '); },
    nowModules() { return this.current.modules.filter(m => this.modules[m]); },
    wantModules() { return this.mode === 'all_in' ? Object.keys(this.modules) : this.selected; },
    turningOn() { return this.wantModules().filter(m => !this.nowModules().includes(m)); },
    turningOff() { return this.nowModules().filter(m => !this.wantModules().includes(m)); },
    changed() {
      if (!this.current.chosen || this.mode !== this.current.mode) return true;
      if (this.mode === 'all_in') return this.planId !== this.current.plan_id;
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
    <button type="button" @click="mode = 'all_in'" :class="mode === 'all_in' ? 'bg-white shadow-sm dark:bg-gray-800' : ''" class="rounded-lg px-4 py-1.5 font-medium text-gray-800 dark:text-white/90" x-show="Object.keys(allIn).length">Kila Kitu · everything</button>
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
          <div class="text-lg font-semibold text-gray-800 dark:text-white/90" x-text="'KES ' + fmt(fee(basePrice() + p.per_unit))"></div>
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
            <span class="block text-[11px] font-medium text-gray-500" x-text="packages.essentials.modules.includes(key) ? 'In Msingi: no extra charge' : '+ KES ' + addons[key] + ' per unit a month · or in ' + inBundles(key)"></span>
          </span>
        </label>
      </template>
    </div>
  </div>

  {{-- Kila Kitu --}}
  <div x-show="mode === 'all_in'" class="mt-4">
    <p class="text-sm text-gray-600 dark:text-gray-300" x-text="allInText.blurb"></p>
    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
      <template x-for="(p, id) in allIn" :key="id">
        <label class="flex cursor-pointer items-center justify-between gap-3 rounded-lg border p-3" :class="Number(id) === planId ? 'border-brand-500 bg-brand-50/40 dark:bg-brand-500/10' : 'border-gray-200 dark:border-gray-700'">
          <span class="flex items-center gap-3"><input type="radio" name="plan_pick" :value="id" @change="planId = Number(id)" :checked="Number(id) === planId">
            <span><span class="block text-sm font-medium text-gray-800 dark:text-white/90" x-text="p.name"></span><span class="block text-xs text-gray-500">Everything included</span></span></span>
          <span class="text-right"><span class="block text-sm font-semibold text-gray-800 dark:text-white/90" x-text="'KES ' + fmt(p.per_unit) + ' / unit'"></span><span class="block text-xs text-gray-500" x-text="'KES ' + fmt(fee(p.per_unit)) + ' a month'"></span></span>
        </label>
      </template>
    </div>
  </div>

  {{-- Decision --}}
  <div class="mt-5 rounded-xl bg-gray-50 p-4 dark:bg-white/5">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <div class="text-xs uppercase tracking-wide text-gray-500">Your choice</div>
        <div class="text-base font-semibold text-gray-800 dark:text-white/90" x-text="choiceLabel()"></div>
        <div class="text-sm text-gray-600 dark:text-gray-300" x-html="changeLine()"></div>
        <div class="mt-1 text-xs font-medium text-brand-600" x-text="allInTip()"></div>
      </div>
      <div class="text-right">
        <div class="text-2xl font-semibold text-gray-800 dark:text-white/90" x-text="kes(total())"></div>
        <div class="text-xs text-gray-500" x-text="'a month · KES ' + fmt(perUnit()) + ' per unit · from your next bill'"></div>
      </div>
    </div>
    <ul class="mt-3 space-y-1 text-xs">
      <template x-for="m in turningOn()" :key="'on' + m"><li class="text-emerald-700 dark:text-emerald-400" x-text="'+ ' + modules[m].label + ' switches on now'"></li></template>
      <template x-for="m in turningOff()" :key="'off' + m"><li class="text-red-700 dark:text-red-400" x-text="'− ' + modules[m].label + ' switches off: its pages close for your team (your data is kept)'"></li></template>
    </ul>
    <form method="POST" action="{{ route('billing.package') }}" class="mt-4" @submit="if (turningOff().length && !confirm('Switch off ' + turningOff().map(m => modules[m].label).join(', ') + '? Your data is kept and you can switch back any time.')) $event.preventDefault()">
      @csrf
      <input type="hidden" name="mode" :value="mode">
      <input type="hidden" name="plan_id" :value="mode === 'all_in' ? planId : ''">
      <template x-for="m in selected" :key="'h' + m"><input type="hidden" name="modules[]" :value="m"></template>
      <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600 disabled:opacity-50" :disabled="!changed()">Save how I pay</button>
      <span class="ml-2 text-xs text-gray-500" x-show="!changed()">No change yet.</span>
    </form>
    <p class="mt-3 text-[11px] text-gray-500" x-show="currency !== 'KES'" x-text="'Bills are in KES. ' + currency + ' amounts are shown for guidance at today\'s rate.'"></p>
  </div>
</div>
