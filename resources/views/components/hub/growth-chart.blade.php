@props(['data', 'title' => 'Pertumbuhan anggota', 'height' => 'h-48', 'heading' => true])
@php $rows = collect($data)->values()->map(fn ($d) => $d + ['full' => $d['full'] ?? $d['label']])->all(); @endphp
<div x-data="growthChart(@js($rows))" x-init="start($el)" class="w-full">
  {{-- Ringkasan --}}
  <div class="flex flex-col gap-4 sm:flex-row sm:flex-nowrap sm:items-start sm:justify-between">
    <div class="min-w-0 flex-1">
      @if($heading)<p class="text-sm font-semibold text-slate-500">{{ $title }}</p>@endif
      <p class="mt-1 flex flex-wrap items-baseline gap-x-3 gap-y-1" aria-live="polite">
        <span class="text-3xl font-extrabold tabular-nums text-[#1d54a0]" x-text="fmt(sum)"></span>
        <span class="text-base font-semibold text-slate-600" x-text="mode === 'new' ? 'anggota baru, ' + cur.full : 'total anggota, akhir ' + cur.full"></span>
        <span x-show="delta !== null" x-cloak class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-sm font-bold" :class="delta >= 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'">
          <svg class="size-3.5" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true"><path :d="delta >= 0 ? 'M6 2l4 6H2z' : 'M6 10L2 4h8z'"/></svg>
          <span x-text="Math.abs(delta) + '% vs bulan lalu'"></span>
        </span>
        <span x-show="delta === null && i === rows.length - 1" x-cloak class="inline-flex rounded-full bg-sky-50 px-2.5 py-0.5 text-sm font-semibold text-slate-600">bulan berjalan</span>
      </p>
    </div>
    <div role="tablist" class="inline-flex h-11 shrink-0 items-center self-start rounded-lg bg-sky-50 p-1 text-sm font-semibold text-slate-600">
      <button type="button" role="tab" :aria-selected="mode === 'new'" @click="setMode('new')" class="inline-flex h-9 items-center rounded-md px-3.5 transition" :class="mode === 'new' ? 'bg-white text-[#1d54a0] shadow-sm' : 'hover:text-[#1d54a0]'">Anggota baru</button>
      <button type="button" role="tab" :aria-selected="mode === 'total'" @click="setMode('total')" class="inline-flex h-9 items-center rounded-md px-3.5 transition" :class="mode === 'total' ? 'bg-white text-[#1d54a0] shadow-sm' : 'hover:text-[#1d54a0]'">Total kumulatif</button>
    </div>
  </div>

  {{-- Grafik garis --}}
  <div class="mt-6 flex gap-2">
    <div class="relative w-9 shrink-0 text-right text-xs font-medium text-slate-400 sm:w-10 {{ $height }}" aria-hidden="true">
      <template x-for="(t, k) in ticks" :key="k"><span class="absolute right-0 -translate-y-1/2 tabular-nums" :style="`top:${100 - k * 25}%`" x-text="short(t)"></span></template>
    </div>
    <div class="min-w-0 flex-1">
      <div x-ref="plot" class="relative {{ $height }} touch-pan-y select-none outline-none focus-visible:ring-2 focus-visible:ring-[#2872c8] rounded-lg" tabindex="0" role="group" aria-label="{{ $title }}, grafik garis per bulan"
        @pointermove="move($event)" @pointerdown="move($event)" @pointerleave="leave($event)" @focus="hover = true" @blur="hover = false"
        @keydown.left.prevent="step(-1)" @keydown.right.prevent="step(1)">
        {{-- garis bantu --}}
        <template x-for="k in 5" :key="k"><span class="pointer-events-none absolute inset-x-0 border-t border-dashed border-sky-100" :style="`top:${(k - 1) * 25}%`"></span></template>

        <svg class="absolute inset-0 size-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"
          :style="`clip-path: inset(-10% ${ready ? '-10%' : '110%'} -10% -10%); transition: clip-path 1.2s cubic-bezier(.65,0,.35,1)`">
          <defs>
            <linearGradient id="gc-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4f9cec" stop-opacity=".38"/><stop offset="1" stop-color="#4f9cec" stop-opacity="0"/></linearGradient>
          </defs>
          <path :d="area" fill="url(#gc-fill)"/>
          <path :d="solid" fill="none" stroke="#2872c8" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
          <path :d="dashed" fill="none" stroke="#2872c8" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="5 6" vector-effect="non-scaling-stroke"/>
        </svg>

        {{-- penunjuk: garis bantu + titik bercahaya --}}
        <template x-if="hover">
          <div class="pointer-events-none absolute inset-0">
            <span class="absolute inset-y-0 border-l border-dashed border-[#6db3f3]" :style="`left:${px(i)}%`"></span>
            <span class="absolute inset-x-0 border-t border-dashed border-[#6db3f3]" :style="`top:${py(i)}%`"></span>
            <span class="absolute size-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-[#2872c8] shadow-[0_0_0_6px_rgba(79,156,236,0.25),0_0_22px_6px_rgba(79,156,236,0.55)]" :style="`left:${px(i)}%; top:${py(i)}%`"></span>
          </div>
        </template>

        {{-- tooltip melayang paling depan --}}
        <div x-show="hover" x-cloak style="display:none" class="pointer-events-none absolute z-40 w-44 rounded-xl bg-white/95 p-3 shadow-xl shadow-sky-900/15 ring-1 ring-sky-200 backdrop-blur transition-[left,top] duration-150 ease-out"
          :style="`left:${px(i)}%; top:${py(i)}%; transform: translate(${px(i) > 62 ? 'calc(-100% - 16px)' : '16px'}, ${py(i) < 35 ? '0%' : '-115%'})`">
          <p class="text-xs font-semibold text-slate-500" x-text="cur.full"></p>
          <p class="mt-0.5 flex items-baseline gap-1.5"><span class="text-2xl font-extrabold tabular-nums text-[#1d54a0]" x-text="'+' + fmt(tipNew)"></span><span class="text-xs font-semibold text-slate-500">anggota baru</span></p>
          <p class="mt-1.5 border-t border-sky-100 pt-1.5 text-xs font-semibold text-slate-600">Total <span class="tabular-nums text-[#2872c8]" x-text="fmt(tipTotal)"></span></p>
        </div>
      </div>

      <div class="relative mt-2 h-4 text-xs font-medium text-slate-500" aria-hidden="true">
        <template x-for="(r, k) in rows" :key="k"><span class="absolute -translate-x-1/2 whitespace-nowrap transition-colors" :class="hover && i === k ? 'font-bold text-[#1d54a0]' : ''" :style="`left:${px(k)}%`" x-text="r.label"></span></template>
      </div>
    </div>
  </div>

  <ul class="sr-only"><template x-for="r in rows"><li x-text="r.full + ': ' + r.value + ' anggota baru, total ' + r.total"></li></template></ul>
</div>

@once
@push('scripts')
<script>
  document.addEventListener('alpine:init', () => {
    Alpine.data('growthChart', (rows) => ({
      rows, mode: 'new', i: rows.length - 1, hover: false, ready: false, ptype: 'mouse',
      sum: 0, tipNew: 0, tipTotal: 0, raf: null,
      get cur() { return this.rows[this.i]; },
      val(r) { return this.mode === 'new' ? r.value : r.total; },
      get raw() { return Math.max(1, ...this.rows.map(r => this.val(r))) * 1.1; },
      get stepv() { const mag = 10 ** Math.floor(Math.log10(this.raw)), u = mag / 4; return Math.ceil(this.raw / 4 / u) * u; },
      get top() { return this.stepv * 4; },
      get ticks() { return [0, 1, 2, 3, 4].map(k => k * this.stepv); },
      px(k) { return 3 + (this.rows.length > 1 ? k / (this.rows.length - 1) : .5) * 94; },
      py(k) { return 100 - (this.val(this.rows[k]) / this.top) * 100; },
      get pts() { return this.rows.map((_, k) => [this.px(k), this.py(k)]); },
      seg(k) { // satu ruas kurva Catmull-Rom antara titik k dan k+1
        const p = this.pts, p0 = p[k - 1] || p[k], p1 = p[k], p2 = p[k + 1], p3 = p[k + 2] || p2, t = .18;
        const c1 = [p1[0] + (p2[0] - p0[0]) * t, p1[1] + (p2[1] - p0[1]) * t], c2 = [p2[0] - (p3[0] - p1[0]) * t, p2[1] - (p3[1] - p1[1]) * t];
        return ` C${c1[0]} ${c1[1]} ${c2[0]} ${c2[1]} ${p2[0]} ${p2[1]}`;
      },
      get line() {
        const p = this.pts; if (p.length < 2) return '';
        let d = `M${p[0][0]} ${p[0][1]}`;
        for (let k = 0; k < p.length - 1; k++) d += this.seg(k);
        return d;
      },
      // Mode "baru": ruas terakhir (bulan berjalan) digambar putus-putus karena datanya belum utuh.
      get solid() {
        const p = this.pts, n = this.mode === 'new' ? p.length - 2 : p.length - 1; if (n < 1) return this.line;
        let d = `M${p[0][0]} ${p[0][1]}`;
        for (let k = 0; k < n; k++) d += this.seg(k);
        return d;
      },
      get dashed() { const p = this.pts; return this.mode === 'new' && p.length > 2 ? `M${p[p.length - 2][0]} ${p[p.length - 2][1]}` + this.seg(p.length - 2) : ''; },
      get area() { const p = this.pts; return this.line ? `${this.line} L${p[p.length - 1][0]} 100 L${p[0][0]} 100 Z` : ''; },
      get delta() {
        const prev = this.rows[this.i - 1];
        if (!prev || (this.i === this.rows.length - 1 && this.mode === 'new')) return null; // bulan berjalan belum utuh
        const a = this.val(this.cur), b = this.val(prev);
        return b ? Math.round((a - b) / b * 100) : null;
      },
      fmt(n) { return new Intl.NumberFormat('id-ID').format(Math.round(n)); },
      short(n) { return n >= 1000 ? (n / 1000).toFixed(n % 1000 ? 1 : 0).replace('.', ',') + 'k' : String(Math.round(n)); },
      move(e) {
        this.ptype = e.pointerType; this.hover = true;
        const b = this.$refs.plot.getBoundingClientRect(), x = (e.clientX - b.left) / b.width * 100;
        let best = 0, bd = 1e9; this.rows.forEach((_, k) => { const dd = Math.abs(this.px(k) - x); if (dd < bd) { bd = dd; best = k; } });
        this.i = best;
      },
      leave(e) { if (e.pointerType !== 'touch') this.hover = false; },
      step(d) { this.hover = true; this.i = Math.min(this.rows.length - 1, Math.max(0, this.i + d)); },
      setMode(m) { this.mode = m; this.tween(); },
      tween() {
        const to = { sum: this.val(this.cur), tipNew: this.cur.value, tipTotal: this.cur.total };
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { Object.assign(this, to); return; }
        const from = { sum: this.sum, tipNew: this.tipNew, tipTotal: this.tipTotal }, t0 = performance.now(), dur = 650;
        cancelAnimationFrame(this.raf);
        const tick = (t) => {
          const p = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - p, 3);
          for (const k in to) this[k] = from[k] + (to[k] - from[k]) * e;
          if (p < 1) this.raf = requestAnimationFrame(tick);
        };
        this.raf = requestAnimationFrame(tick);
      },
      start(el) {
        this.$watch('i', () => this.tween());
        const go = () => { this.ready = true; this.tween(); };
        if (!('IntersectionObserver' in window)) { go(); return; }
        new IntersectionObserver(([e], o) => { if (e.isIntersecting) { go(); o.disconnect(); } }, { threshold: .3 }).observe(el);
      },
    }));
  });
</script>
@endpush
@endonce
