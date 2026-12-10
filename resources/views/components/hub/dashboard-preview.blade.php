@once
@push('styles')
<style>
  /* Bingkai dashboard rebah di awal, tegak saat masuk layar (pola Aceternity "container scroll"). Tanpa dukungan: tampil tegak. */
  @supports (animation-timeline: view()) {
    .hub-tilt { animation: hub-tilt linear both; animation-timeline: view(); animation-range: entry 0% cover 45%; }
    @keyframes hub-tilt { from { transform: perspective(1400px) rotateX(22deg) scale(.9); opacity: .6; } to { transform: perspective(1400px) rotateX(0) scale(1); opacity: 1; } }
  }
  @media (prefers-reduced-motion: reduce) { .hub-tilt { animation: none !important; } }
</style>
@endpush
@endonce
@php
  $menu = [['Dashboard', true], ['Koperasi Teraktif'], ['Peta Lokasi']];
  $groups = ['Manajemen Koperasi' => ['Data Koperasi'], 'Manajemen Pengguna' => ['Data Pengguna', 'Verifikasi Admin Koperasi'], 'Konten & Edukasi' => ['Artikel & Berita'], 'Master Data' => ['Jenis Tabungan', 'Pengaturan']];
  $cards = [['Total Koperasi Terdaftar', '128', '120 koperasi aktif'], ['Total Anggota Aktif', '8.416', 'Akumulasi lintas koperasi'], ['Admin Koperasi Aktif', '131', 'Admin terverifikasi'], ['Menunggu Verifikasi', '4', 'Pendaftaran belum diverifikasi'], ['Total Simpanan', 'Rp 2,4 M', 'Pokok + wajib + sukarela'], ['Omset Marketplace', 'Rp 182 jt', '312 order selesai']];
@endphp
<section id="dashboard" class="relative z-10 -mt-40 px-4 sm:-mt-48 lg:-mt-56" aria-labelledby="dash-h">
  <h2 id="dash-h" class="sr-only">Pratinjau dashboard setelah masuk</h2>
  <div class="hub-tilt relative mx-auto max-w-6xl origin-top overflow-hidden rounded-[1.75rem] bg-[#b9d7f6] shadow-[0_30px_80px_-30px_rgba(40,114,200,0.45)] ring-1 ring-white/60">
    {{-- Bilah atas: lambang, pencarian, avatar --}}
    <div class="flex items-center justify-between gap-4 px-4 py-3 sm:px-5" aria-hidden="true">
      <span class="flex items-center gap-2 rounded-2xl bg-white px-3 py-1.5"><img src="{{ asset('assets/logos/hub-mark.webp') }}" alt="" class="size-7"><span class="text-sm font-bold text-[#2872c8]">Koperasi Hub</span></span>
      <span class="flex items-center gap-2">
        <span class="hidden w-56 rounded-full bg-white/60 px-4 py-1.5 text-sm text-slate-500 sm:block">Cari</span>
        <span class="flex size-8 items-center justify-center rounded-full bg-[#2872c8] text-xs font-bold text-white">SA</span>
      </span>
    </div>
    <div class="grid gap-0 px-2 pb-0 md:grid-cols-[14rem_1fr] sm:px-3">
      <aside class="hidden rounded-tl-3xl bg-[#f6faff] p-4 md:block" aria-hidden="true">
        <ul class="space-y-1">
          @foreach($menu as $m)
            <li class="rounded-xl px-3 py-2 text-sm font-semibold {{ ($m[1] ?? false) ? 'bg-white text-[#2872c8] shadow-sm ring-1 ring-sky-100' : 'text-slate-600' }}">{{ $m[0] }}</li>
          @endforeach
        </ul>
        @foreach($groups as $g => $items)
          <p class="mt-5 px-3 text-xs font-semibold text-slate-400">{{ $g }}</p>
          <ul class="mt-1 space-y-1">@foreach($items as $i)<li class="rounded-xl px-3 py-2 text-sm font-medium text-slate-600">{{ $i }}</li>@endforeach</ul>
        @endforeach
      </aside>
      <div class="rounded-t-3xl bg-white p-5 sm:p-7 md:rounded-tl-none">
        <div class="flex items-center justify-between gap-3">
          <p class="text-xl font-extrabold text-slate-900 sm:text-2xl">Dashboard Koperasi</p>
          <span class="rounded-full bg-sky-100 px-3 py-1 text-xs font-semibold text-[#2872c8]">Contoh tampilan</span>
        </div>
        <div class="mt-4 hidden grid-cols-3 gap-3 rounded-2xl p-4 ring-1 ring-slate-100 sm:grid" aria-hidden="true">
          @foreach(['Periode', 'Tanggal Mulai', 'Tanggal Akhir'] as $f)
            <div><p class="text-xs font-semibold text-slate-700">{{ $f }}</p><p class="mt-1.5 rounded-lg border border-slate-200 px-3 py-2 text-xs text-slate-400">{{ $loop->first ? 'Pilih periode' : '09/12/2026' }}</p></div>
          @endforeach
        </div>
        <p class="mt-5 text-sm font-bold text-slate-800">Ringkasan statistik platform</p>
        <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-3">
          @foreach($cards as [$l, $v, $n])
            <div class="rounded-2xl border-l-[3px] border-[#3b8fe6] bg-white p-4 shadow-sm ring-1 ring-slate-100">
              <p class="text-xs font-medium text-slate-500 sm:text-sm">{{ $l }}</p>
              <p class="mt-1 text-2xl font-extrabold text-slate-900 sm:text-3xl">{{ $v }}</p>
              <p class="mt-1 text-xs font-medium text-[#2d7fd6] sm:text-sm">{{ $n }}</p>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </div>
  {{-- Transisi di bawah dashboard: dasar biru muda yang memudar ke putih --}}
  <div class="pointer-events-none relative -mt-px h-16 overflow-hidden sm:h-40" aria-hidden="true">
    <div class="absolute inset-x-0 top-0 mx-auto h-full max-w-6xl bg-gradient-to-b from-[#b9d7f6]/50 via-[#dcebfb]/40 to-transparent blur-2xl"></div>
    <div class="absolute inset-x-0 bottom-0 h-24 bg-gradient-to-t from-white to-transparent"></div>
  </div>
</section>
