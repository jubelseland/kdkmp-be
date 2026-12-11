@php
  $groups = [
    ['Pengurus', 'Kelola koperasi dari dasbor web', ['Data keanggotaan dan verifikasi anggota', 'Simpanan, pinjaman, dan pembukuan', 'Unit usaha dan kasir', 'Laporan dan SHU']],
    ['Anggota', 'Pantau hak Anda dari aplikasi ponsel', ['Saldo dan riwayat simpanan', 'Pengajuan serta status pinjaman', 'Pengumuman dari pengurus']],
    ['Masyarakat', 'Kenali koperasi di sekitar Anda', ['Portal publik tiap koperasi', 'Unit usaha, pengurus, dan galeri kegiatan', 'Kabar dan berita koperasi']],
  ];
@endphp
<section id="layanan" class="scroll-mt-24 bg-white px-4 py-16 sm:py-24" aria-labelledby="layanan-h">
  <div class="mx-auto grid max-w-6xl gap-10 lg:grid-cols-[minmax(0,20rem)_1fr] lg:gap-16">
    <div class="lg:sticky lg:top-28 lg:self-start">
      <h2 id="layanan-h" class="text-3xl font-extrabold text-[#1d54a0] sm:text-4xl">Layanan</h2>
      <p class="mt-3 text-lg leading-8 text-slate-600">Layanan Koperasi Hub dibagi menurut siapa yang memakainya.</p>
    </div>
    <ol class="divide-y divide-sky-100 border-y border-sky-100">
      @foreach($groups as $i => [$title, $lead, $items])
        <li class="grid gap-4 py-7 sm:grid-cols-[3rem_1fr] sm:gap-6">
          <span class="text-4xl font-extrabold tabular-nums leading-none text-[#f2a900]">0{{ $i + 1 }}</span>
          <div>
            <h3 class="text-xl font-bold text-[#1d54a0]">{{ $title }}</h3>
            <p class="mt-1 text-base text-slate-600">{{ $lead }}</p>
            <ul class="mt-4 grid gap-x-8 gap-y-2 sm:grid-cols-2">
              @foreach($items as $it)
                <li class="flex items-start gap-2 text-base leading-7 text-slate-700">
                  <svg class="mt-1.5 size-4 shrink-0 text-[#2872c8]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                  {{ $it }}
                </li>
              @endforeach
            </ul>
          </div>
        </li>
      @endforeach
    </ol>
  </div>
</section>
