{{-- Summary: manfaat bergabung untuk calon anggota ASN --}}
@props(['bg' => 'bg-[#eaf1f9]'])
@php
$benefits = [
    [
        'title' => 'Manfaat keanggotaan',
        'body' => 'Akses produk simpanan dan pinjaman yang disesuaikan untuk pegawai, dengan proses yang jelas di aplikasi dan sekretariat.',
        'link' => ['Lihat layanan', route('layanan')],
    ],
    [
        'title' => 'Layanan usaha',
        'body' => 'Pengadaan barang dan jasa serta skema kepemilikan kendaraan melalui jalur koperasi yang resmi.',
        'link' => ['Lihat layanan', route('layanan')],
    ],
    [
        'title' => 'Pendaftaran digital',
        'body' => 'Calon anggota dapat memulai pendaftaran dari tombol di situs ini, lalu melengkapi berkas sesuai panduan pengurus.',
        'link' => ['Mulai daftar', route('register')],
    ],
];
@endphp

<section class="relative isolate overflow-hidden {{ $bg }} py-20 sm:py-28" id="ringkasan">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -right-24 -top-20 w-[28rem] opacity-[0.13] sm:w-[36rem]" aria-hidden="true">

  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <div class="grid items-end gap-x-16 gap-y-10 lg:grid-cols-12">
      <div class="lg:col-span-7">
        <h2 data-reveal class="text-lg font-semibold leading-7 text-[#1a5fad]">Untuk ASN Pemprov Banten</h2>
        <p data-reveal data-reveal-delay="80" class="mt-3 text-balance text-4xl font-bold tracking-tight text-[#0b3a6e] sm:text-5xl lg:text-6xl lg:leading-[1.05]">
          Satu koperasi, layanan yang menopang
          <span class="scribble">kebutuhan harian</span>
          anggota
        </p>
      </div>

      <div class="lg:col-span-5">
        <p data-reveal data-reveal-delay="160" class="text-lg leading-8 text-slate-600 sm:text-xl sm:leading-9">
          KPRI KORPRI Banten melayani pegawai di lingkungan Pemerintah Provinsi Banten: simpan pinjam, pengadaan, kendaraan, dan layanan pendukung seperti cleaning service.
        </p>
        <div data-reveal data-reveal-delay="240" class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
          <a href="{{ route('register') }}"
            class="inline-flex h-12 items-center justify-center rounded-md bg-[#c9a227] px-6 text-base font-semibold text-[#072845] transition hover:bg-[#e8d48b]">
            Daftar Anggota
          </a>
          <a href="{{ route('layanan') }}"
            class="inline-flex h-12 items-center justify-center rounded-md border border-[#0b3a6e]/30 px-6 text-base font-semibold text-[#0b3a6e] transition hover:border-[#0b3a6e] hover:bg-white">
            Lihat Layanan
          </a>
        </div>
      </div>
    </div>

    <dl class="mt-16 border-t-2 border-[#0b3a6e] sm:mt-20">
      @foreach($benefits as $benefit)
      <div data-reveal data-reveal-delay="{{ $loop->index * 100 }}"
        class="grid gap-x-12 gap-y-3 border-b border-[#b9cfea] py-8 sm:py-10 md:grid-cols-12">
        <dt class="text-2xl font-bold tracking-tight text-[#0b3a6e] sm:text-3xl md:col-span-4">{{ $benefit['title'] }}</dt>
        <dd class="md:col-span-8">
          <p class="max-w-2xl text-lg leading-8 text-slate-600 sm:text-xl sm:leading-9">{{ $benefit['body'] }}</p>
          <a href="{{ $benefit['link'][1] }}" class="mt-4 inline-block text-base font-semibold text-[#1a5fad] underline decoration-[#1a5fad]/30 underline-offset-4 transition hover:decoration-[#1a5fad]">
            {{ $benefit['link'][0] }}
          </a>
        </dd>
      </div>
      @endforeach
    </dl>
  </div>
</section>
