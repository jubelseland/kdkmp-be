@extends('layouts.hub')

@section('title', 'Koperasi Hub – Satu Pintu Digital Koperasi Indonesia')
@section('meta_description', 'Koperasi Hub menyatukan koperasi desa, kelurahan, dan umum: keanggotaan, simpan pinjam, usaha, dan portal publik tiap koperasi dalam satu aplikasi.')

@section('content')
<x-hub.splash />
<main>
  <x-hub.hero :stats="$stats" :tenants="$tenants" />
  <x-hub.dashboard-preview />
  <x-hub.banner :stats="$stats" />
  <x-hub.sambutan />
  <x-hub.layanan />
  <x-hub.bento />

  {{-- Card tenant koperasi --}}
  <section id="koperasi" class="scroll-mt-24 bg-white px-4 py-16 sm:py-20" aria-labelledby="koperasi-h"
    x-data="{
      q: '', busy: false, ctrl: null,
      async search() {
        this.ctrl?.abort(); this.ctrl = new AbortController(); this.busy = true;
        try {
          const r = await fetch(@js(route('koperasi.search')) + '?q=' + encodeURIComponent(this.q.trim()), { signal: this.ctrl.signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
          if (r.ok) this.$refs.grid.innerHTML = await r.text();
          this.busy = false;
        } catch (e) { if (e.name !== 'AbortError') this.busy = false; }
      }
    }">
    <div class="mx-auto max-w-6xl">
      <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <h2 id="koperasi-h" class="text-3xl font-extrabold text-[#1d54a0] sm:text-4xl">Koperasi di Koperasi Hub</h2>
          <p class="mt-3 text-lg text-slate-600">Pilih koperasi untuk melihat portalnya.</p>
        </div>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
          <form role="search" @submit.prevent="search()" class="relative sm:w-80">
            <label class="sr-only" for="cari-koperasi">Cari koperasi</label>
            <input id="cari-koperasi" type="search" x-model="q" @input.debounce.350ms="search()" placeholder="Cari nama atau desa koperasi" autocomplete="off"
              class="h-11 w-full rounded-full border-0 bg-white pl-5 pr-12 text-base ring-1 ring-sky-200 placeholder:text-slate-500 focus:ring-2 focus:ring-[#2872c8]">
            <button type="submit" aria-label="Cari koperasi" class="absolute right-1 top-1 flex size-9 items-center justify-center rounded-full bg-[#2872c8] text-white transition-colors hover:bg-[#1f62b4]">
              <svg x-show="!busy" class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4-4"/></svg>
              <svg x-show="busy" x-cloak class="size-4 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M12 3a9 9 0 1 0 9 9"/></svg>
            </button>
          </form>
          <a href="{{ route('koperasi.index') }}" class="inline-flex h-11 shrink-0 items-center justify-center rounded-full bg-[#2872c8] px-6 font-bold text-white transition-colors hover:bg-[#1f62b4]">Lihat semua koperasi</a>
        </div>
      </div>
      <div class="mt-8" x-ref="grid" aria-live="polite" :class="busy && 'opacity-60 transition-opacity'">
        @include('pages.hub.partials.tenant-grid', ['tenants' => $tenants])
      </div>
    </div>
  </section>

  {{-- Statistik --}}
  <section id="statistik" class="relative isolate scroll-mt-24 bg-[#eaf3fd] px-4 py-24 sm:py-32" aria-labelledby="statistik-h">
    <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-28 bg-gradient-to-b from-white to-transparent" aria-hidden="true"></div>
    <div class="pointer-events-none absolute inset-x-0 bottom-0 -z-10 h-28 bg-gradient-to-t from-white to-transparent" aria-hidden="true"></div>
    <div class="mx-auto max-w-6xl">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <h2 id="statistik-h" class="text-3xl font-extrabold text-[#1d54a0] sm:text-4xl">Statistik Koperasi Hub</h2>
      </div>

      <dl class="mt-8 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach([[$stats['cooperatives'], 'Koperasi aktif'], [$stats['members'], 'Anggota terverifikasi'], [$stats['villages'], 'Desa/kelurahan'], [$stats['male'] + $stats['female'] > 0 ? round($stats['female'] / max(1, $stats['male'] + $stats['female']) * 100) : 0, 'Persen anggota perempuan']] as [$v, $l])
          <div class="rounded-2xl bg-white p-5 ring-1 ring-sky-100">
            <dd class="text-3xl font-extrabold tabular-nums text-[#2872c8] sm:text-4xl">{{ \App\Support\HubLanding::number((int) $v) }}</dd>
            <dt class="mt-1 text-sm leading-snug text-slate-600 sm:text-base">{{ $l }}</dt>
          </div>
        @endforeach
      </dl>

      <div class="mt-3 grid gap-3 lg:grid-cols-5">
        <div class="rounded-2xl bg-white p-5 ring-1 ring-sky-100 sm:p-6 lg:col-span-3">
          <x-hub.growth-chart :data="\App\Support\HubLanding::memberGrowth()" />
        </div>
        <div class="rounded-2xl bg-white p-5 ring-1 ring-sky-100 sm:p-6 lg:col-span-2">
          <p class="mb-4 text-sm font-semibold text-slate-600">Komposisi anggota</p>
          <x-hub.donut label="Perbandingan anggota" unit="Anggota" :segments="[['label' => 'Laki-laki', 'value' => $stats['male'], 'color' => '#2872c8'], ['label' => 'Perempuan', 'value' => $stats['female'], 'color' => '#f5b800']]" />
        </div>
      </div>
    </div>
  </section>

  <x-hub.daftar />
  <x-hub.news :articles="$articles" />
  <x-hub.cta bg="bg-[#f3f8fe]" />
</main>
@endsection
