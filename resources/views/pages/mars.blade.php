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

  <div class="mx-auto max-w-3xl px-4 sm:px-6">
    <div class="rounded-2xl bg-white ring-1 ring-[#cfdced]">
      {{-- Kontrol: menempel di bawah navbar saat lirik digulir --}}
      <div class="sticky top-24 z-10 flex flex-wrap items-center gap-x-5 gap-y-3 rounded-t-2xl border-b border-[#cfdced] bg-white p-4 sm:px-8">
        <button type="button" @click="toggle()" :disabled="!available" class="{{ $btn }} min-w-36 bg-[#c9a227] text-[#072845] hover:bg-[#e8d48b] disabled:cursor-not-allowed disabled:opacity-60">
          <span x-text="playing ? 'Jeda' : 'Putar mars'">Putar mars</span>
        </button>
        <p class="text-lg font-semibold tabular-nums text-[#0b3a6e]" aria-live="off">
          <span x-text="clock(time)">0:00</span> <span class="font-normal text-slate-600">/</span> <span x-text="clock(duration)">0:00</span>
        </p>
        <label x-show="sync" class="ml-auto flex cursor-pointer items-center gap-3 text-base font-semibold text-slate-800">
          <input type="checkbox" x-model="auto" class="size-5 accent-[#0b3a6e]">
          Ikuti lirik
        </label>
      </div>

      <p x-show="!available" x-cloak class="border-b border-[#cfdced] bg-[#eaf1f9] px-4 py-3 text-base text-slate-800 sm:px-8">
        Pemutar musik belum tersedia di halaman ini.
      </p>

      <div x-ref="list" class="space-y-12 px-4 pb-32 pt-12 text-center sm:px-8 sm:pt-16">
        @php $i = 0; @endphp
        @foreach($stanzas as $stanza)
        <ul class="space-y-2">
          @foreach($stanza as $text)
          <li>
            <button type="button" data-i="{{ $i }}" @click="jump({{ $i }})"
              :aria-current="active === {{ $i }} ? 'true' : null"
              :class="active === {{ $i }}
                ? 'bg-[#d6e5f6] font-bold text-[#0b3a6e]'
                : (active > {{ $i }} ? 'text-slate-600' : 'text-slate-900')"
              class="w-full rounded-xl px-4 py-2 text-2xl font-medium leading-9 transition-colors duration-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0b3a6e] sm:text-3xl sm:leading-10"
              :disabled="!sync">{{ $text }}</button>
          </li>
          @php $i++; @endphp
          @endforeach
        </ul>
        @endforeach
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
