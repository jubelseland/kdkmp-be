@extends('layouts.hub')

@section('title', $portal->name.' – Portal Koperasi Hub')
@section('meta_description', 'Portal '.$portal->name.': unit usaha, data keanggotaan, pengurus, dan kabar koperasi.')

@section('content')
@php
  $fmt = fn ($n) => \App\Support\HubLanding::number((int) $n);
  $total = max(1, $male + $female);
  $pct = fn ($n) => round($n / $total * 100);
  $edge = 'pointer-events-none absolute inset-x-0 -z-10 h-28 from-white to-transparent';
  $tableWrap = 'overflow-hidden rounded-xl border border-sky-100 bg-white';
  $th = 'h-11 px-4 text-left align-middle text-sm font-medium text-slate-500';
  $td = 'px-4 py-3.5 align-middle';
@endphp
<main>
  {{-- Hero portal: foto penuh dengan judul di tengah, kartu angka menumpang di tepi bawah --}}
  <section id="beranda" class="relative isolate bg-white">
    <div class="relative isolate flex min-h-[34rem] items-center justify-center overflow-hidden bg-slate-700 px-4 pb-44 pt-32 text-center sm:min-h-[38rem] sm:pt-36">
      @if($gallery->isNotEmpty())
        <img src="{{ $gallery->first()->url }}" alt="" class="absolute inset-0 -z-10 size-full object-cover">
      @endif
      <div class="absolute inset-0 -z-10 bg-gradient-to-b from-black/45 via-black/35 to-black/20" aria-hidden="true"></div>
      <div class="absolute inset-x-0 bottom-0 -z-10 h-56 bg-gradient-to-t from-white via-white/70 to-transparent" aria-hidden="true"></div>
      <div class="mx-auto max-w-4xl">
        <span class="mx-auto flex size-20 items-center justify-center rounded-2xl bg-white p-2.5 shadow-lg sm:size-24">
          <img src="{{ \App\Support\HubLanding::logo($portal) }}" alt="Logo {{ $portal->name }}" class="size-full object-contain">
        </span>
        <p class="mt-6 text-base font-semibold text-white/90">{{ $portal->type?->value === 'kdkmp' ? 'Koperasi Desa/Kelurahan Merah Putih' : 'Koperasi Umum' }}</p>
        <h1 class="mt-2 text-balance text-4xl font-extrabold leading-[1.1] tracking-tight text-white sm:text-6xl">{{ $portal->name }}</h1>
        @if($location)<p class="mt-4 text-lg text-white/90">{{ $location }}</p>@endif
        <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
          <a href="{{ config('app.mobile_apps.member') }}" target="_blank" rel="noopener" class="inline-flex h-12 items-center justify-center rounded-full bg-white px-8 text-base font-bold text-[#2872c8] transition hover:bg-sky-50">Daftar Keanggotaan</a>
          <a href="#unit-usaha" class="inline-flex h-12 items-center justify-center rounded-full bg-white/15 px-8 text-base font-semibold text-white ring-1 ring-white/50 backdrop-blur transition hover:bg-white/25">Lihat Unit Usaha</a>
        </div>
      </div>
    </div>

    <div class="relative z-10 mx-auto -mt-32 max-w-6xl px-4 pb-16">
      <div class="overflow-hidden rounded-[1.75rem] bg-white shadow-[0_24px_70px_-30px_rgba(40,114,200,0.55)] ring-1 ring-sky-100">
        <dl class="grid grid-cols-2 sm:grid-cols-4">
          @foreach([[$fmt($members), 'Total anggota'], [$fmt($male), 'Anggota laki-laki'], [$fmt($female), 'Anggota perempuan'], [$fmt($units->count()), 'Unit usaha']] as [$v, $l])
            <div class="px-5 py-6 text-center border-sky-100 {{ $loop->index % 2 ? 'border-l' : '' }} {{ $loop->index > 1 ? 'border-t sm:border-t-0' : '' }} {{ $loop->index > 0 ? 'sm:border-l' : '' }}">
              <dd class="text-3xl font-extrabold tabular-nums text-[#2872c8] sm:text-4xl">{{ $v }}</dd>
              <dt class="mt-1 text-sm text-slate-600">{{ $l }}</dt>
            </div>
          @endforeach
        </dl>
        <ul class="grid gap-x-8 gap-y-3 border-t border-sky-100 bg-sky-50/50 px-6 py-5 text-base text-slate-700 sm:grid-cols-3">
          @if($portal->address)<li class="flex gap-3"><svg class="mt-0.5 size-5 shrink-0 text-[#2872c8]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z"/></svg><span><span class="block text-sm text-slate-500">Alamat</span>{{ $portal->address }}</span></li>@endif
          @if($portal->legal_number)<li class="flex gap-3"><svg class="mt-0.5 size-5 shrink-0 text-[#2872c8]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg><span><span class="block text-sm text-slate-500">Badan hukum</span>{{ $portal->legal_number }}</span></li>@endif
          @if($portal->established_date)<li class="flex gap-3"><svg class="mt-0.5 size-5 shrink-0 text-[#2872c8]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M5 11h14M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg><span><span class="block text-sm text-slate-500">Berdiri</span>{{ $portal->established_date->translatedFormat('j F Y') }}</span></li>@endif
        </ul>
      </div>
    </div>
  </section>

  {{-- Unit usaha --}}
  <section id="unit-usaha" class="scroll-mt-24 bg-gradient-to-b from-white via-[#f3f8fe] to-[#f3f8fe] px-4 py-16 sm:py-24" aria-labelledby="unit-h">
    <div class="mx-auto max-w-6xl">
      <h2 id="unit-h" class="text-2xl font-extrabold text-[#1d54a0] sm:text-4xl">Unit Usaha</h2>
      <p class="mt-2 text-lg text-slate-600">Kegiatan usaha yang dijalankan koperasi untuk anggota dan warga sekitar.</p>
      @if($units->isNotEmpty())
        @php
          $icons = [
            'perdagangan' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.3 2.3c-.6.6-.2 1.7.7 1.7H17M17 17a2 2 0 100 4 2 2 0 000-4zM9 17a2 2 0 100 4 2 2 0 000-4z',
            'keuangan' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z',
            'pertanian' => 'M12 21V10m0 0c0-3 2-5 6-5 0 4-2 6-6 5zm0 3c0-2-1.5-4-5-4 0 3 1.5 4.5 5 4z',
            'kesehatan' => 'M12 9v6m3-3H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z',
            'logistik' => 'M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1M5 17a2 2 0 104 0m-4 0a2 2 0 114 0m6 0a2 2 0 104 0m-4 0a2 2 0 114 0',
          ];
          $fallbackIcon = 'M3 21h18M5 21V9m14 12V9M3 9l2-5h14l2 5M9 21v-6h6v6';
        @endphp
        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          @foreach($units as $u)
            @php
              $key = collect(array_keys($icons))->first(fn ($k) => str_contains(mb_strtolower((string) $u->business_type), $k));
            @endphp
            <article class="group relative flex flex-col rounded-2xl bg-white p-6 ring-1 ring-sky-100 transition duration-300 hover:-translate-y-0.5 hover:shadow-lg hover:shadow-sky-900/10">
              <div class="flex items-start justify-between gap-3">
                <span class="flex size-12 items-center justify-center rounded-2xl bg-sky-50 text-[#2872c8] transition-colors group-hover:bg-[#2872c8] group-hover:text-white">
                  <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $key ? $icons[$key] : $fallbackIcon }}"/></svg>
                </span>
                @if($u->business_type)<span class="rounded-full bg-sky-50 px-3 py-1 text-sm font-medium text-[#2872c8]">{{ $u->business_type }}</span>@endif
              </div>
              <h3 class="mt-5 text-lg font-bold leading-snug text-slate-900">{{ $u->title }}</h3>
              @if($u->kbli_code)<p class="mt-1 text-sm text-slate-500">KBLI {{ $u->kbli_code }}</p>@endif
            </article>
          @endforeach
        </div>
      @else
        <p class="mt-8 rounded-2xl border border-dashed border-sky-200 bg-[#f3f8fe] p-8 text-center text-slate-600">Unit usaha belum dipublikasikan.</p>
      @endif
    </div>
  </section>

  {{-- Data keanggotaan --}}
  <section id="anggota" class="relative isolate scroll-mt-24 bg-[#eaf3fd] px-4 py-24 sm:py-28" aria-labelledby="anggota-h">
    <div class="{{ $edge }} top-0 bg-gradient-to-b" aria-hidden="true"></div>
    <div class="{{ $edge }} bottom-0 bg-gradient-to-t" aria-hidden="true"></div>
    <div class="mx-auto max-w-6xl">
      <h2 id="anggota-h" class="text-2xl font-extrabold text-[#1d54a0] sm:text-4xl">Data Keanggotaan</h2>
      <p class="mt-2 text-lg text-slate-600">Ringkasan anggota aktif. Data pribadi anggota tidak ditampilkan.</p>

      <div class="mt-8 grid gap-4 lg:grid-cols-[18rem_1fr]">
        <div class="rounded-2xl bg-white p-6 ring-1 ring-sky-100">
          <x-hub.donut label="Perbandingan anggota" unit="Anggota" :segments="[['label' => 'Laki-laki', 'value' => $male, 'color' => '#2872c8'], ['label' => 'Perempuan', 'value' => $female, 'color' => '#f5b800']]" />
        </div>

        {{-- Tabel gaya shadcn dengan tab --}}
        <div x-data="{ tab: 'gender' }" class="rounded-2xl bg-white p-4 ring-1 ring-sky-100 sm:p-6">
          <div role="tablist" class="inline-flex h-11 items-center rounded-lg bg-sky-50 p-1 text-sm font-medium text-slate-600">
            <button type="button" role="tab" :aria-selected="tab === 'gender'" @click="tab = 'gender'" class="inline-flex h-9 items-center rounded-md px-4 transition" :class="tab === 'gender' ? 'bg-white text-[#1d54a0] shadow-sm' : 'hover:text-[#1d54a0]'">Jenis kelamin</button>
            <button type="button" role="tab" :aria-selected="tab === 'month'" @click="tab = 'month'" class="inline-flex h-9 items-center rounded-md px-4 transition" :class="tab === 'month' ? 'bg-white text-[#1d54a0] shadow-sm' : 'hover:text-[#1d54a0]'">Per bulan</button>
          </div>

          <div x-show="tab === 'gender'" class="mt-4 {{ $tableWrap }}">
            <table class="w-full caption-bottom text-base">
              <caption class="border-t border-sky-100 py-3 text-sm text-slate-500">Komposisi anggota aktif berdasarkan jenis kelamin.</caption>
              <thead class="border-b border-sky-100 bg-sky-50/60"><tr><th class="{{ $th }}">Kategori</th><th class="{{ $th }} text-right">Jumlah</th><th class="{{ $th }} text-right">Persen</th><th class="{{ $th }} hidden w-1/3 sm:table-cell"><span class="sr-only">Proporsi</span></th></tr></thead>
              <tbody>
                @foreach([['Laki-laki', $male, '#2872c8'], ['Perempuan', $female, '#f5b800']] as [$l, $n, $c])
                  <tr class="border-b border-sky-100 transition-colors hover:bg-sky-50/60">
                    <td class="{{ $td }} font-medium text-slate-900"><span class="mr-2 inline-block size-2.5 rounded-full" style="background: {{ $c }}"></span>{{ $l }}</td>
                    <td class="{{ $td }} text-right tabular-nums">{{ $fmt($n) }}</td>
                    <td class="{{ $td }} text-right tabular-nums text-slate-600">{{ $pct($n) }}%</td>
                    <td class="{{ $td }} hidden sm:table-cell"><div class="h-2 rounded-full bg-sky-100"><div class="h-2 rounded-full" style="width: {{ $pct($n) }}%; background: {{ $c }}"></div></div></td>
                  </tr>
                @endforeach
              </tbody>
              <tfoot class="bg-sky-50/60 font-semibold text-slate-900"><tr><td class="{{ $td }}">Total</td><td class="{{ $td }} text-right tabular-nums">{{ $fmt($members) }}</td><td class="{{ $td }} text-right tabular-nums">100%</td><td class="hidden sm:table-cell"></td></tr></tfoot>
            </table>
          </div>

          <div x-show="tab === 'month'" x-cloak style="display:none" class="mt-4 {{ $tableWrap }}">
            <table class="w-full caption-bottom text-base">
              <caption class="border-t border-sky-100 py-3 text-sm text-slate-500">Anggota yang bergabung dalam enam bulan terakhir.</caption>
              <thead class="border-b border-sky-100 bg-sky-50/60"><tr><th class="{{ $th }}">Bulan</th><th class="{{ $th }} text-right">Anggota baru</th><th class="{{ $th }} text-right">Total anggota</th></tr></thead>
              <tbody>
                @foreach($monthly as $row)
                  <tr class="border-b border-sky-100 last:border-0 transition-colors hover:bg-sky-50/60">
                    <td class="{{ $td }} font-medium text-slate-900">{{ $row['label'] }}</td>
                    <td class="{{ $td }} text-right tabular-nums">+{{ $fmt($row['value']) }}</td>
                    <td class="{{ $td }} text-right tabular-nums text-slate-600">{{ $fmt($row['total']) }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </section>

  {{-- Galeri --}}
  <section id="galeri" class="scroll-mt-24 bg-white px-4 py-16 sm:py-20" aria-labelledby="galeri-h">
    <div class="mx-auto max-w-6xl" x-data="{ open: null }" @keydown.escape.window="open = null">
      <h2 id="galeri-h" class="text-2xl font-extrabold text-[#1d54a0] sm:text-4xl">Galeri Kegiatan</h2>
      <p class="mt-2 text-lg text-slate-600">Dokumentasi gerai dan kegiatan koperasi.</p>
      @if($gallery->isNotEmpty())
        <div class="mt-8 grid grid-cols-2 gap-3 md:grid-cols-4 md:grid-rows-2">
          @foreach($gallery as $k => $photo)
            <button type="button" @click="open = {{ $k }}" aria-label="Perbesar foto: {{ $photo->title }}"
              class="group relative overflow-hidden rounded-2xl bg-sky-50 outline-none ring-1 ring-sky-100 focus-visible:ring-2 focus-visible:ring-[#2872c8] {{ $k === 0 ? 'col-span-2 row-span-2 aspect-[4/3] md:aspect-auto' : 'aspect-[4/3]' }}">
              <img src="{{ $photo->url }}" alt="{{ $photo->title }}" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">
              <span class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-[#1d54a0]/80 to-transparent p-3 pt-10 text-left text-sm font-semibold text-white opacity-100 sm:opacity-0 sm:transition sm:group-hover:opacity-100">{{ $photo->title }}</span>
            </button>
          @endforeach
        </div>

        <div x-show="open !== null" x-cloak style="display:none" class="fixed inset-0 z-[60] flex items-center justify-center bg-[#0b2a52]/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-label="Foto galeri" @click.self="open = null">
          @foreach($gallery as $k => $photo)
            <figure x-show="open === {{ $k }}" class="relative w-full max-w-4xl overflow-hidden rounded-2xl bg-white" style="display:none">
              <img src="{{ $photo->url }}" alt="{{ $photo->title }}" class="max-h-[75vh] w-full object-contain bg-slate-100">
              <figcaption class="flex items-start justify-between gap-4 p-4 sm:p-5">
                <span><span class="block text-lg font-bold text-[#1d54a0]">{{ $photo->title }}</span><span class="block text-base text-slate-600">{{ $photo->caption }}@if($photo->taken_on) &middot; {{ $photo->taken_on->translatedFormat('j F Y') }}@endif</span></span>
              </figcaption>
              <button type="button" @click="open = null" class="absolute right-3 top-3 flex size-11 items-center justify-center rounded-full bg-white/90 text-[#1d54a0] shadow hover:bg-white" aria-label="Tutup"><svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg></button>
              <button type="button" @click="open = (open + {{ $gallery->count() - 1 }}) % {{ $gallery->count() }}" class="absolute left-3 top-1/3 flex size-11 items-center justify-center rounded-full bg-white/90 text-[#1d54a0] shadow hover:bg-white" aria-label="Foto sebelumnya"><svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 5l-7 7 7 7"/></svg></button>
              <button type="button" @click="open = (open + 1) % {{ $gallery->count() }}" class="absolute right-3 top-1/3 flex size-11 items-center justify-center rounded-full bg-white/90 text-[#1d54a0] shadow hover:bg-white" aria-label="Foto berikutnya"><svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></button>
            </figure>
          @endforeach
        </div>
      @else
        <div class="mt-8 rounded-2xl border border-dashed border-sky-200 bg-[#f3f8fe] p-10 text-center">
          <p class="text-lg font-semibold text-slate-800">Foto kegiatan belum diunggah</p>
        </div>
      @endif
    </div>
  </section>

  {{-- Struktur organisasi --}}
  <section id="pengurus" class="relative isolate scroll-mt-24 bg-[#eaf3fd] px-4 py-24 sm:py-28" aria-labelledby="pengurus-h">
    <div class="{{ $edge }} top-0 bg-gradient-to-b" aria-hidden="true"></div>
    <div class="{{ $edge }} bottom-0 bg-gradient-to-t" aria-hidden="true"></div>
    <div class="mx-auto max-w-6xl">
      <div class="mx-auto max-w-2xl text-center">
        <h2 id="pengurus-h" class="text-2xl font-extrabold text-[#1d54a0] sm:text-4xl">Struktur Organisasi</h2>
        <p class="mt-3 text-lg leading-8 text-slate-600">Garis menunjukkan jalur tanggung jawab: tiap jabatan melapor ke jabatan di atasnya.</p>
      </div>
      @if($pengurus->isNotEmpty() || $pengawas->isNotEmpty())
        <div class="org mt-12" style="--org-line: #8bb4e0" x-data="orgFit">
          <div x-ref="frame" class="flex justify-center overflow-x-auto px-2 py-2 lg:overflow-visible lg:p-0">
            <div :style="size" class="w-full lg:w-auto lg:shrink-0">
              <div x-ref="chart" :style="scaleStyle" class="w-full origin-top-left lg:w-max">
                <ul class="org-root"><x-hub.org-node :node="\App\Support\HubLanding::orgTree($portal, $pengurus, $pengawas, $units)" /></ul>
              </div>
            </div>
          </div>
        </div>
      @else
        <p class="mt-10 rounded-2xl border border-dashed border-sky-200 bg-white/70 p-8 text-center text-slate-600">Susunan pengurus belum dipublikasikan.</p>
      @endif
    </div>
  </section>

  <x-hub.news :articles="$articles" title="Kabar Koperasi" />
  <x-hub.cta bg="bg-white" />
</main>
@endsection
