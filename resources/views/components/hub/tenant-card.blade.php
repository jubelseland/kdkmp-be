@props(['t'])
{{-- Sampul diambil dari foto pertama galeri, sama dengan banner hero portalnya. Logo duduk penuh di
     area putih (tidak menumpuk foto), sejajar dengan nama. Badge di foto menampilkan nama desa/kelurahan,
     dan centang verifikasi menandai koperasi yang sudah berbadan hukum. --}}
@php $village = trim(explode(',', $t['location'])[0]); @endphp
<article class="group flex h-full flex-col overflow-hidden rounded-2xl bg-white ring-1 ring-sky-100 transition-shadow hover:shadow-lg hover:shadow-sky-900/10">
  <div class="relative h-28 shrink-0 overflow-hidden bg-sky-100">
    @if($t['cover'])
      <img src="{{ $t['cover'] }}" alt="" loading="lazy" width="480" height="224" class="size-full object-cover transition duration-500 group-hover:scale-105">
    @endif
    <span class="absolute left-3 top-3 rounded-full bg-white/90 px-2.5 py-1 text-xs font-bold text-[#1d54a0]">{{ $village }}</span>
  </div>
  <div class="flex flex-1 flex-col px-5 pt-4 pb-5">
    <div class="flex items-center gap-3">
      <span class="relative flex size-14 shrink-0 items-center justify-center rounded-xl bg-white p-1.5 ring-1 ring-sky-100">
        <img src="{{ $t['logo'] }}" alt="Logo {{ $t['name'] }}" loading="lazy" width="48" height="48" class="size-full object-contain">
        @if($t['verified'] ?? false)
          <span class="absolute -bottom-1 -right-1 flex size-5 items-center justify-center" title="Koperasi berbadan hukum">
            <svg class="size-5 text-[#2872c8] drop-shadow-[0_0_0_2px_#fff] [filter:drop-shadow(0_0_1.5px_#fff)]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
              <path d="M12.00 0.40L12.50 0.54L12.97 0.94L13.38 1.49L13.75 2.05L14.11 2.50L14.48 2.73L14.93 2.72L15.45 2.51L16.06 2.21L16.69 1.94L17.29 1.83L17.80 1.95L18.16 2.33L18.37 2.91L18.45 3.59L18.49 4.26L18.58 4.82L18.79 5.21L19.18 5.42L19.74 5.51L20.41 5.55L21.09 5.63L21.67 5.84L22.05 6.20L22.17 6.71L22.06 7.31L21.79 7.94L21.49 8.55L21.28 9.07L21.27 9.52L21.50 9.89L21.95 10.25L22.51 10.62L23.06 11.03L23.46 11.50L23.60 12.00L23.46 12.50L23.06 12.97L22.51 13.38L21.95 13.75L21.50 14.11L21.27 14.48L21.28 14.93L21.49 15.45L21.79 16.06L22.06 16.69L22.17 17.29L22.05 17.80L21.67 18.16L21.09 18.37L20.41 18.45L19.74 18.49L19.18 18.58L18.79 18.79L18.58 19.18L18.49 19.74L18.45 20.41L18.37 21.09L18.16 21.67L17.80 22.05L17.29 22.17L16.69 22.06L16.06 21.79L15.45 21.49L14.93 21.28L14.48 21.27L14.11 21.50L13.75 21.95L13.38 22.51L12.97 23.06L12.50 23.46L12.00 23.60L11.50 23.46L11.03 23.06L10.62 22.51L10.25 21.95L9.89 21.50L9.52 21.27L9.07 21.28L8.55 21.49L7.94 21.79L7.31 22.06L6.71 22.17L6.20 22.05L5.84 21.67L5.63 21.09L5.55 20.41L5.51 19.74L5.42 19.18L5.21 18.79L4.82 18.58L4.26 18.49L3.59 18.45L2.91 18.37L2.33 18.16L1.95 17.80L1.83 17.29L1.94 16.69L2.21 16.06L2.51 15.45L2.72 14.93L2.73 14.48L2.50 14.11L2.05 13.75L1.49 13.38L0.94 12.97L0.54 12.50L0.40 12.00L0.54 11.50L0.94 11.03L1.49 10.62L2.05 10.25L2.50 9.89L2.73 9.52L2.72 9.07L2.51 8.55L2.21 7.94L1.94 7.31L1.83 6.71L1.95 6.20L2.33 5.84L2.91 5.63L3.59 5.55L4.26 5.51L4.82 5.42L5.21 5.21L5.42 4.82L5.51 4.26L5.55 3.59L5.63 2.91L5.84 2.33L6.20 1.95L6.71 1.83L7.31 1.94L7.94 2.21L8.55 2.51L9.07 2.72L9.52 2.73L9.89 2.50L10.25 2.05L10.62 1.49L11.03 0.94L11.50 0.54Z"/>
            </svg>
            <svg class="absolute size-2.5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6.5 12.5 3.6 3.6 7.4-7.6"/></svg>
            <span class="sr-only">Berbadan hukum</span>
          </span>
        @endif
      </span>
      <h3 class="min-w-0 line-clamp-2 text-base font-bold leading-snug text-slate-900">{{ $t['name'] }}</h3>
    </div>
    <div class="mt-auto flex gap-2 pt-4" x-data="{ copied: false, url: @js(route('portal', $t['slug'])), name: @js($t['name']),
        copy() {
          const done = () => { this.copied = true; clearTimeout(this.timer); this.timer = setTimeout(() => this.copied = false, 2200); };
          if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(this.url).then(done, () => this.fallback(done)); } else { this.fallback(done); }
        },
        fallback(done) {
          const el = document.createElement('textarea');
          el.value = this.url; el.setAttribute('readonly', ''); el.style.cssText = 'position:fixed;opacity:0';
          document.body.appendChild(el); el.select();
          try { document.execCommand('copy'); done(); } catch (e) {}
          el.remove();
        } }">
      <a href="{{ route('portal', $t['slug']) }}" class="flex h-10 flex-1 items-center justify-center gap-1.5 rounded-full bg-[#2872c8] text-sm font-bold text-white transition-colors hover:bg-[#1f62b4] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2872c8]" aria-label="Situs portal {{ $t['name'] }}">
        Situs Portal
        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
      </a>
      <button type="button" @click="copy()" class="relative flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-full text-[#2872c8] ring-1 ring-sky-200 transition-colors hover:bg-sky-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2872c8]" :aria-label="copied ? 'Link tersalin' : 'Salin link ' + name">
        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="18" cy="5" r="2.8"/><circle cx="6" cy="12" r="2.8"/><circle cx="18" cy="19" r="2.8"/>
          <path d="m8.4 10.6 7.2-4.2M8.4 13.4l7.2 4.2"/>
        </svg>
        <span x-show="copied" x-transition.opacity x-cloak role="status" class="pointer-events-none absolute bottom-full right-0 mb-2 w-max rounded-lg bg-white px-3 py-1.5 text-xs font-bold text-[#1d54a0] shadow-md ring-1 ring-sky-200">Berhasil disalin</span>
      </button>
    </div>
  </div>
</article>
