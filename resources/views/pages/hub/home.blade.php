@extends('layouts.hub')

@section('title', 'Koperasi Hub – Satu Pintu Digital Koperasi Indonesia')
@section('meta_description', 'Koperasi Hub menyatukan koperasi desa, kelurahan, dan umum: keanggotaan, simpan pinjam, usaha, dan portal publik tiap koperasi dalam satu aplikasi.')

@section('content')
<x-hub.splash />
<main>
  <x-hub.hero :stats="$stats" :tenants="$tenants" />
  <x-hub.dashboard-preview />
  <x-hub.sambutan />
  <x-hub.bento />

  {{-- Card tenant koperasi --}}
  <section id="koperasi" class="scroll-mt-24 bg-white px-4 py-16 sm:py-20" aria-labelledby="koperasi-h">
    <div class="mx-auto max-w-6xl">
      <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h2 id="koperasi-h" class="text-3xl font-extrabold text-[#1d54a0] sm:text-4xl">Koperasi di Koperasi Hub</h2>
          <p class="mt-3 text-lg text-slate-600">Pilih koperasi untuk melihat portalnya.</p>
        </div>
        <a href="{{ route('koperasi.index') }}" class="inline-flex h-11 shrink-0 items-center justify-center self-start rounded-full bg-[#2872c8] px-6 font-bold text-white transition-colors hover:bg-[#1f62b4] sm:self-auto">Lihat semua koperasi</a>
      </div>
      @if(count($tenants))
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          @foreach($tenants as $t)<x-hub.tenant-card :t="$t" />@endforeach
        </div>
      @else
        <p class="mt-8 rounded-2xl bg-white p-8 text-center text-slate-600 ring-1 ring-sky-100">Belum ada koperasi yang ditampilkan.</p>
      @endif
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

  <x-hub.news :articles="$articles" />
  <x-hub.cta bg="bg-[#f3f8fe]" />
</main>
@endsection
