@php
$bgm = config('app.landing_bgm');
$bgmFile = filled($bgm['file'] ?? null) ? asset($bgm['file']) : null;
$bgmVideo = $bgmFile ? null : ($bgm['youtube_id'] ?? null);
@endphp

@if($bgmFile || $bgmVideo)
{{-- Musik latar: tombol ikon nyala/mati di kiri bawah. Logika di landing.js (bgmPlayer), tooltip pegas di springTip. --}}
<div x-data="bgmPlayer(@js(['file' => $bgmFile, 'videoId' => $bgmVideo]))" x-show="!failed" x-cloak
  class="fixed bottom-5 left-4 z-40 sm:left-6">
  <div class="relative" x-data="springTip" @mouseenter="open()" @mouseleave="close()">
    <button type="button" data-bgm-toggle @click="toggle()"
      @pointermove="move($event)" @focus="focused($event)" @blur="close()"
      :aria-label="action"
      :data-on="playing"
      class="bgm-button relative grid size-12 place-items-center rounded-full text-white focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#c9a227]">
      <svg x-show="playing" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M11 5 6 9H3v6h3l5 4V5Z" fill="currentColor" fill-opacity=".25"/>
        <path d="M15.5 8.5a5 5 0 0 1 0 7"/>
        <path d="M18.5 5.5a9 9 0 0 1 0 13"/>
      </svg>
      <svg x-show="!playing" x-cloak class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M11 5 6 9H3v6h3l5 4V5Z" fill="currentColor" fill-opacity=".25"/>
        <path d="m16 9.5 5 5"/>
        <path d="m21 9.5-5 5"/>
      </svg>
    </button>

    {{-- Tooltip ala Aceternity AnimatedTooltip. Hanya visual: nama tombol sudah ada di aria-label. --}}
    <div class="bgm-tip pointer-events-none absolute left-full top-1/2 z-50 ml-4 -translate-y-1/2" :data-open="show" aria-hidden="true">
      <div x-ref="tilt" class="bgm-tip-tilt relative flex flex-col items-center justify-center whitespace-nowrap rounded-md bg-black px-4 py-2 shadow-xl">
        <div class="absolute inset-x-10 -bottom-px z-30 h-px w-[20%] bg-gradient-to-r from-transparent via-[#c9a227] to-transparent"></div>
        <div class="absolute -bottom-px left-10 z-30 h-px w-[40%] bg-gradient-to-r from-transparent via-sky-500 to-transparent"></div>
        <div class="relative z-30 text-base font-bold text-white" x-text="action">Nyalakan suara</div>
        <div class="text-sm text-white/80">{{ $bgm['title'] ?? 'Musik latar' }}</div>
      </div>
    </div>
  </div>

  {{-- Wadah pemutar YouTube, di luar layar. Tidak dipakai bila memakai file audio. --}}
  @if($bgmVideo)
  <div x-ref="yt" aria-hidden="true" class="pointer-events-none fixed -left-[9999px] top-0 h-[200px] w-[200px] overflow-hidden"></div>
  @endif
</div>
@endif
