{{-- Package builder (PackageController::builder, App\Support\Packages): pick modules, see the fee for your units, save. --}}
@php $b = $builder; @endphp
<script>
function packageBuilder(b) {
  return {
    ...b,
    type: 0, band: 3, manualUnits: b.expected || 10,
    selected: [...(b.current.chosen ? b.current.modules : b.packages[b.recommended].modules)].filter(m => b.modules[m]),
    fmt(n) { return Math.round(n).toLocaleString('en-KE'); },
    unitWord(one) { const u = this.price === null ? this.priceList.types[this.type].unit : 'unit'; return one || this.units() === 1 ? u : u + 's'; },
    basePrice() { return this.price !== null ? this.price : this.priceList.types[this.type].rates[this.band]; },
    units() { return this.inUse + this.vacant > 0 ? this.inUse + this.vacant : (this.manualUnits || 0); },
    base() { const inUse = this.inUse + this.vacant > 0 ? this.inUse : (this.manualUnits || 0); return inUse * this.basePrice() + this.vacant * this.basePrice() * (100 - this.vacantRate) / 100; },
    uplift(key, extra) { const p = this.packages[key]; return p.uplift + extra.filter(m => !p.modules.includes(m)).reduce((s, m) => s + (this.addons[m] || 0), 0); },
    best() {
      let best = null;
      for (const [key, p] of Object.entries(this.packages)) {
        const missing = this.selected.filter(m => !p.modules.includes(m));
        if (missing.some(m => this.addons[m] === undefined)) continue;
        const u = this.uplift(key, missing);
        if (!best || u < best.uplift) best = { key, addons: missing, uplift: u };
      }
      return best || { key: 'white_label', addons: [], uplift: this.packages.white_label.uplift };
    },
    total() { return this.base() * (1 + this.best().uplift / 100); },
    nowTotal() { return this.base() * (1 + (this.current.chosen ? this.current.uplift : 0) / 100); },
    get nowLabel() { return this.current.chosen ? this.packages[this.current.key].label + (this.current.addons.length ? ' + ' + this.current.addons.length + ' add-on' + (this.current.addons.length > 1 ? 's' : '') : '') : 'Every module (no package yet)'; },
    bestLabel() { const b = this.best(); return this.packages[b.key].label + (b.addons.length ? ' + ' + b.addons.map(m => this.modules[m].label).join(', ') : ''); },
    changeLine() {
      const d = this.total() - this.nowTotal();
      if (Math.abs(d) < 1) return 'Same as you pay now.';
      return (d > 0 ? '<span class="text-amber-700">KES ' + this.fmt(d) + ' more</span>' : '<span class="text-emerald-700">KES ' + this.fmt(-d) + ' less</span>') + ' a month than now.';
    },
    inPackages(m) { return Object.entries(this.packages).filter(([k, p]) => p.modules.includes(m)).map(([k, p]) => p.label).join(', '); },
    nowModules() { return this.current.modules.filter(m => this.modules[m]); },
    turningOn() { return this.selected.filter(m => !this.nowModules().includes(m)); },
    turningOff() { return this.nowModules().filter(m => !this.selected.includes(m)); },
    changed() { const b = this.best(); return !this.current.chosen || b.key !== this.current.key || [...b.addons].sort().join() !== [...this.current.addons].sort().join(); },
    pick(key) { this.selected = [...this.packages[key].modules].filter(m => this.modules[m]); },
  };
}
</script>
<div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/[0.03]" x-data="packageBuilder(@js($b))" x-cloak>
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Your package</h3>
      <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Pick what your business needs and see the monthly fee for your units straight away. Changes apply from your next bill.</p>
    </div>
    <div class="text-right text-sm">
      <div class="text-gray-500 dark:text-gray-400">Now</div>
      <div class="font-semibold text-gray-800 dark:text-white/90" x-text="nowLabel"></div>
    </div>
  </div>

  {{-- Base price: theirs, or pick from the price list --}}
  <template x-if="price === null">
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
    <span x-text="units() + ' ' + unitWord() + (vacant ? ' (' + vacant + ' vacant at half price)' : '')"></span> ·
    base <span x-text="'KES ' + fmt(basePrice()) + ' per ' + unitWord(1) + ' a month'"></span><span x-show="price === null"> (price list estimate; your account manager confirms your price)</span>
  </p>

  {{-- Packages --}}
  <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <template x-for="(p, key) in packages" :key="key">
      <button type="button" @click="pick(key)" class="rounded-xl border p-3 text-left transition"
              :class="best().key === key && !best().addons.length ? 'border-brand-500 ring-2 ring-brand-500/30' : 'border-gray-200 hover:border-gray-300 dark:border-gray-700'">
        <div class="flex items-center justify-between gap-2">
          <span class="font-semibold text-gray-800 dark:text-white/90" x-text="p.label"></span>
          <span x-show="key === recommended" class="rounded-full bg-brand-50 px-2 py-0.5 text-[10px] font-semibold text-brand-600 dark:bg-brand-500/15">For you</span>
        </div>
        <div class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90" x-text="'KES ' + fmt(base() * (1 + p.uplift / 100))"></div>
        <div class="text-xs text-gray-500" x-text="'a month' + (p.uplift ? ' · +' + p.uplift + '%' : '')"></div>
        <p class="mt-2 text-xs text-gray-600 dark:text-gray-400" x-text="p.blurb"></p>
      </button>
    </template>
  </div>

  {{-- Build it: modules --}}
  <div class="mt-5">
    <h4 class="text-sm font-semibold text-gray-800 dark:text-white/90">Build it yourself</h4>
    <p class="text-xs text-gray-500 dark:text-gray-400">Always included: <span x-text="core.join(', ')"></span>.</p>
    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
      <template x-for="(m, key) in modules" :key="key">
        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700" :class="selected.includes(key) ? 'bg-gray-50 dark:bg-white/5' : ''">
          <input type="checkbox" class="mt-1 rounded" :value="key" x-model="selected">
          <span class="min-w-0">
            <span class="block text-sm font-medium text-gray-800 dark:text-white/90" x-text="m.label"></span>
            <span class="block text-xs text-gray-500 dark:text-gray-400" x-text="m.blurb"></span>
            <span class="block text-[11px] text-gray-400" x-text="packages.essentials.modules.includes(key) ? 'In every package' : (addons[key] ? 'Add-on +' + addons[key] + '% · in ' + inPackages(key) : '')"></span>
          </span>
        </label>
      </template>
    </div>
  </div>

  {{-- Decision --}}
  <div class="mt-5 rounded-xl bg-gray-50 p-4 dark:bg-white/5">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <div class="text-xs uppercase tracking-wide text-gray-500">Best for what you picked</div>
        <div class="text-base font-semibold text-gray-800 dark:text-white/90" x-text="bestLabel()"></div>
        <div class="text-sm text-gray-600 dark:text-gray-300" x-html="changeLine()"></div>
      </div>
      <div class="text-right">
        <div class="text-2xl font-semibold text-gray-800 dark:text-white/90" x-text="'KES ' + fmt(total())"></div>
        <div class="text-xs text-gray-500">a month, from your next bill</div>
      </div>
    </div>
    <ul class="mt-3 space-y-1 text-xs">
      <template x-for="m in turningOn()" :key="'on' + m"><li class="text-emerald-700 dark:text-emerald-400" x-text="'+ ' + modules[m].label + ' switches on now'"></li></template>
      <template x-for="m in turningOff()" :key="'off' + m"><li class="text-red-700 dark:text-red-400" x-text="'− ' + modules[m].label + ' switches off: its pages close for your team (your data is kept)'"></li></template>
    </ul>
    <form method="POST" action="{{ route('billing.package') }}" class="mt-4" @submit="if (turningOff().length && !confirm('Switch off ' + turningOff().map(m => modules[m].label).join(', ') + '? Your data is kept and you can switch back any time.')) $event.preventDefault()">
      @csrf
      <template x-for="m in selected" :key="'h' + m"><input type="hidden" name="modules[]" :value="m"></template>
      <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600 disabled:opacity-50" :disabled="!changed()">Save my package</button>
      <span class="ml-2 text-xs text-gray-500" x-show="!changed()">No change yet.</span>
    </form>
  </div>
</div>

