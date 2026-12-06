@extends('layouts.app')

@section('title', 'Mars KORPRI - KPRI KORPRI Banten')
@section('meta_description', 'Mars KORPRI lengkap dengan liriknya. Putar lagunya dan ikuti lirik yang tersorot baris demi baris.')

@section('content')
@php
$btn = 'inline-flex h-12 items-center justify-center rounded-md px-6 text-base font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0b3a6e]';
@endphp

<x-landing.header.page-hero
    crumb="Mars KORPRI"
    parent="Tentang Kami"
    :parent-url="route('tentang')"
    title="Mars KORPRI"
    description="Putar lagunya dan ikuti liriknya baris demi baris."
    image="assets/images/img-gallery-3.jpeg" />

<section x-data="marsLyrics(@js($config))" class="relative isolate overflow-clip bg-[#eaf1f9] py-12 sm:py-20">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -right-32 top-16 w-[30rem] opacity-[0.13]" aria-hidden="true">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -left-36 bottom-10 w-[30rem] rotate-180 opacity-[0.13]" aria-hidden="true">

  <div class="mx-auto max-w-2xl px-4 sm:px-6">
    {{-- Pemutar: kartu gelap, lirik bergulir di dalam kotaknya sendiri --}}
    <div class="relative isolate overflow-hidden rounded-[2rem] bg-[#06182b] p-6 text-white shadow-xl ring-1 ring-[#0b3a6e] sm:p-9">
      <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
        class="pointer-events-none absolute -bottom-24 -right-24 -z-10 w-[26rem] max-w-none opacity-[0.08]" aria-hidden="true">

      <div class="flex items-start justify-between gap-4">
        <div>
          <p class="text-base text-slate-400">KPRI KORPRI Banten</p>
          <h2 class="mt-1 text-3xl font-bold tracking-tight sm:text-4xl">Mars KORPRI</h2>
        </div>
        <div class="mars-eq mt-2" :data-playing="playing" aria-hidden="true">
          <span></span><span></span><span></span><span></span><span></span><span></span><span></span>
        </div>
      </div>

      <p x-show="!available" x-cloak class="mt-5 rounded-lg bg-white/10 px-4 py-3 text-base text-slate-100">
        Pemutar musik belum tersedia di halaman ini.
      </p>

      <div x-ref="list" @wheel.passive="holdFollow()" @touchstart.passive="holdFollow()" @pointerdown="holdFollow()"
        class="mars-lyrics relative mt-6 h-[24rem] overflow-y-auto overscroll-contain sm:h-[27rem]">
        <div class="space-y-9 py-[10.5rem]">
          @php $i = 0; @endphp
          @foreach($stanzas as $stanza)
          <ul class="space-y-3">
            @foreach($stanza as $text)
            <li>
              <button type="button" data-i="{{ $i }}" @click="jump({{ $i }})"
                :aria-current="active === {{ $i }} ? 'true' : null"
                :class="active === {{ $i }}
                  ? 'text-white'
                  : (active > {{ $i }} ? 'text-slate-500 hover:text-slate-300' : 'text-slate-400 hover:text-white')"
                class="block w-full text-left text-2xl font-semibold leading-snug transition-colors duration-300 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#c9a227] sm:text-3xl"
                :disabled="!sync">{{ $text }}</button>
            </li>
            @php $i++; @endphp
            @endforeach
          </ul>
          @endforeach
        </div>
      </div>

      <div class="mt-6">
        <input type="range" min="0" step="0.1" :max="duration || 1" :value="time" :disabled="!available"
          @input="scrub($event.target.value)" aria-label="Posisi lagu"
          :style="`--p:${percent}%`"
          class="h-2 w-full cursor-pointer appearance-none rounded-full bg-[linear-gradient(to_right,#c9a227_var(--p),rgba(255,255,255,.25)_var(--p))] accent-[#c9a227] disabled:cursor-not-allowed disabled:opacity-60">
        <div class="mt-2 flex justify-between text-base tabular-nums text-slate-300" aria-live="off">
          <span x-text="clock(time)">0:00</span>
          <span x-text="clock(duration)">0:00</span>
        </div>
      </div>

      <div class="mt-5 flex items-center justify-center gap-5">
        <button type="button" @click="previousLine()" :disabled="!sync" aria-label="Baris sebelumnya"
          class="grid size-12 place-items-center rounded-full text-white transition hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c9a227] disabled:opacity-40">
          <svg class="size-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 5h2v14H6zM20 5v14L9.5 12z"/></svg>
        </button>
        <button type="button" @click="toggle()" :disabled="!available"
          class="inline-flex h-14 min-w-40 items-center justify-center gap-2 rounded-full bg-[#c9a227] px-8 text-lg font-bold text-[#072845] transition hover:bg-[#e8d48b] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:cursor-not-allowed disabled:opacity-60">
          <svg x-show="!playing" class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4.5v15l13-7.5z"/></svg>
          <svg x-show="playing" x-cloak class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 5h4v14H6zM14 5h4v14h-4z"/></svg>
          <span x-text="playing ? 'Jeda' : 'Putar mars'">Putar mars</span>
        </button>
        <button type="button" @click="nextLine()" :disabled="!sync" aria-label="Baris berikutnya"
          class="grid size-12 place-items-center rounded-full text-white transition hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c9a227] disabled:opacity-40">
          <svg class="size-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 5h2v14h-2zM4 5v14l10.5-7z"/></svg>
        </button>
      </div>
    </div>

    {{-- Perekam waktu lirik: hanya muncul di lokal dengan ?rekam=1 --}}
    @if($config['record'])
    <div class="mt-8 rounded-2xl bg-[#0b3a6e] p-6 text-white sm:p-8">
      <h2 class="text-2xl font-bold">Rekam waktu lirik</h2>
      <p class="mt-2 text-lg leading-8 text-slate-100">Tekan tombol (atau spasi) tepat saat setiap baris mulai dinyanyikan. Kalau terlewat, pakai Ulangi baris.</p>

      <template x-if="!rec.on">
        <button type="button" @click="startRecording()" class="{{ $btn }} mt-6 bg-[#c9a227] text-[#072845] hover:bg-[#e8d48b]">Mulai rekam dari awal</button>
      </template>

      <template x-if="rec.on && rec.idx < lines.length">
        <div class="mt-6">
          <p class="text-base text-[#e8d48b]">Baris <span x-text="rec.idx + 1"></span> dari <span x-text="lines.length"></span></p>
          <p class="mt-2 text-3xl font-bold leading-9" x-text="lines[rec.idx].text"></p>
          <div class="mt-6 flex flex-wrap gap-3">
            <button type="button" @click="mark()" class="{{ $btn }} h-14 bg-[#c9a227] px-8 text-lg text-[#072845] hover:bg-[#e8d48b]">Baris ini dimulai sekarang</button>
            <button type="button" @click="undo()" :disabled="rec.idx === 0" class="{{ $btn }} bg-white/10 text-white ring-1 ring-white/40 hover:bg-white/20 disabled:opacity-50">Ulangi baris sebelumnya</button>
          </div>
        </div>
      </template>

      <template x-if="rec.on && rec.idx >= lines.length">
        <div class="mt-6">
          <p class="text-xl font-semibold">Semua baris sudah ditandai.</p>
          <button type="button" @click="save()" class="{{ $btn }} mt-4 bg-[#c9a227] text-[#072845] hover:bg-[#e8d48b]">Simpan waktu</button>
        </div>
      </template>
    </div>
    @elseif($config['local'] && ! $config['calibrated'])
    <p class="mt-6 text-center text-base text-slate-700">
      Waktu lirik belum direkam, sorotan memakai perkiraan (hanya terlihat di lokal).
      <a href="{{ route('tentang.mars', ['rekam' => 1]) }}" class="font-semibold text-[#1a5fad] underline underline-offset-4">Rekam sekarang</a>
    </p>
    @endif
  </div>
</section>
@endsection
