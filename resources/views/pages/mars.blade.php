@extends('layouts.app')

@section('title', 'Mars KORPRI - KPRI KORPRI Banten')
@section('meta_description', 'Mars KORPRI lengkap dengan liriknya. Putar lagunya dan ikuti lirik yang tersorot baris demi baris.')

@section('content')
<x-landing.header.page-hero
    crumb="Mars KORPRI"
    parent="Tentang Kami"
    :parent-url="route('tentang')"
    title="Mars KORPRI"
    description="Putar lagunya dan ikuti liriknya baris demi baris."
    image="assets/images/pengukuhan-sambutan.webp" />

<section x-data="marsLyrics(@js($config))" :class="full && 'z-[60]'" class="relative isolate overflow-clip bg-[#eaf1f9] py-12 sm:py-20">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -right-32 top-16 w-[30rem] opacity-[0.13]" aria-hidden="true">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -left-36 bottom-10 w-[30rem] rotate-180 opacity-[0.13]" aria-hidden="true">

  <div class="mx-auto max-w-2xl px-4 sm:px-6">
    {{-- Pemutar: kartu gelap, lirik bergulir di dalam kotaknya sendiri. Layar penuh memakai kartu yang sama. --}}
    <div :style="full ? `min-height:${slotHeight}px` : ''">
      <div x-ref="card" @fullscreenchange="fullscreenChanged()" @keydown.escape.window="full && closeFull()"
        :class="full ? 'fixed inset-0 z-[70] overflow-y-auto rounded-none p-5 sm:p-10' : 'relative rounded-[2rem] p-6 shadow-xl ring-1 ring-[#0b3a6e] sm:p-9'"
        class="isolate overflow-hidden bg-[#06182b] text-white">
        <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
          class="pointer-events-none absolute -bottom-24 -right-24 -z-10 w-[26rem] max-w-none opacity-[0.08]" aria-hidden="true">

        <div :class="full ? 'mx-auto flex h-full max-w-4xl flex-col' : ''">
          <div class="flex items-start justify-between gap-4">
            <div>
              <p class="text-base text-slate-400">KPRI KORPRI Banten</p>
              <h2 class="mt-1 text-3xl font-bold tracking-tight sm:text-4xl">Mars KORPRI</h2>
            </div>
            <div class="flex items-center gap-3">
              <div class="mars-eq" :data-playing="playing" aria-hidden="true">
                <span></span><span></span><span></span><span></span><span></span><span></span><span></span>
              </div>
              <button type="button" @click="toggleFull()" :aria-label="full ? 'Keluar layar penuh' : 'Tampilkan layar penuh'"
                class="grid size-11 place-items-center rounded-full text-white transition hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c9a227]">
                <svg x-show="!full" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>
                <svg x-show="full" x-cloak class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4v5H4M15 4v5h5M9 20v-5H4M15 20v-5h5"/></svg>
              </button>
            </div>
          </div>

          <p x-show="!available" x-cloak class="mt-5 rounded-lg bg-white/10 px-4 py-3 text-base text-slate-100">
            Pemutar musik belum tersedia di halaman ini.
          </p>

          <div x-ref="list" @wheel.passive="holdFollow()" @touchstart.passive="holdFollow()" @pointerdown="holdFollow()"
            :class="full ? 'min-h-0 flex-1' : 'h-[24rem] sm:h-[27rem]'"
            class="mars-lyrics relative mt-6 overflow-y-auto overscroll-contain">
            <div :class="full ? 'py-[40vh]' : 'py-[10.5rem]'" class="space-y-9">
              @php $i = 0; @endphp
              @foreach($stanzas as $stanza)
              <ul class="space-y-3">
                @foreach($stanza as $text)
                <li>
                  <button type="button" data-i="{{ $i }}" @click="jump({{ $i }})"
                    :aria-current="active === {{ $i }} ? 'true' : null"
                    :class="[
                      active === {{ $i }} ? 'text-white' : (active > {{ $i }} ? 'text-slate-500 hover:text-slate-300' : 'text-slate-400 hover:text-white'),
                      full ? 'text-3xl sm:text-5xl' : 'text-2xl sm:text-3xl',
                    ]"
                    class="block w-full text-left font-semibold leading-snug transition-colors duration-300 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#c9a227]"
                    :disabled="!sync">{{ $text }}</button>
                </li>
                @php $i++; @endphp
                @endforeach
              </ul>
              @endforeach
            </div>
          </div>

          <div class="mt-6">
            <input type="range" min="0" step="0.1" x-effect="$el.max = duration || 1; $el.value = time" :disabled="!available"
              @input="scrub($event.target.value)" aria-label="Posisi lagu"
              :style="`--p:${percent}%`"
              class="mars-range h-2 w-full cursor-pointer appearance-none rounded-full bg-[linear-gradient(to_right,#c9a227_var(--p),rgba(255,255,255,.25)_var(--p))] disabled:cursor-not-allowed disabled:opacity-60">
            <div class="mt-2 flex justify-between text-base tabular-nums text-slate-300" aria-live="off">
              <span x-text="clock(time)">0:00</span>
              <span x-text="clock(duration)">0:00</span>
            </div>
          </div>

          <div class="mt-5 flex justify-center">
            <button type="button" @click="toggle()" :disabled="!available"
              class="inline-flex h-16 min-w-48 items-center justify-center gap-3 rounded-full bg-[#c9a227] px-10 text-xl font-bold text-[#072845] shadow-lg shadow-black/30 transition duration-150 hover:bg-[#e8d48b] active:scale-95 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-white/70 disabled:cursor-not-allowed disabled:opacity-60">
              <svg x-show="!playing" class="size-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4.5v15l13-7.5z"/></svg>
              <svg x-show="playing" x-cloak class="size-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 5h4v14H6zM14 5h4v14h-4z"/></svg>
              <span x-text="playing ? 'Jeda' : 'Putar mars'">Putar mars</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
@endsection
