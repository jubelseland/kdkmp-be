@php
$featured = [
    'title' => 'Simpan Pinjam',
    'description' => 'Simpanan dan pinjaman anggota dengan alur pengajuan yang transparan untuk kebutuhan pribadi maupun keluarga ASN.',
    'points' => ['Simpanan anggota', 'Pinjaman untuk kebutuhan pribadi dan keluarga', 'Alur pengajuan yang transparan'],
];

$services = [
    [
        'title' => 'Pengadaan Barang & Jasa',
        'description' => 'Fasilitasi pengadaan melalui koperasi untuk kebutuhan operasional dan layanan yang mendukung anggota.',
    ],
    [
        'title' => 'Kepemilikan Kendaraan',
        'description' => 'Skema kepemilikan kendaraan melalui koperasi agar proses lebih teratur dan terdokumentasi.',
    ],
    [
        'title' => 'Cleaning Service',
        'description' => 'Layanan pendukung cleaning service bagi anggota yang membutuhkan kebersihan ruang kerja atau fasilitas terkait.',
    ],
];
@endphp

<section class="bg-white py-20 sm:py-28" id="layanan">
  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <div data-reveal class="max-w-3xl">
      <h2 class="text-lg font-semibold leading-7 text-[#1a5fad]">Layanan</h2>
      <p class="mt-3 text-balance text-4xl font-bold tracking-tight text-[#0b3a6e] sm:text-5xl lg:leading-[1.08]">
        Apa yang bisa Anda ajukan sebagai anggota
      </p>
      <p class="mt-6 text-lg leading-8 text-slate-600 sm:text-xl sm:leading-9">
        Empat layanan utama KPRI KORPRI Banten. Detail syarat dan kuota mengikuti kebijakan pengurus yang berlaku.
      </p>
    </div>

    <div class="mt-14 grid overflow-hidden rounded-3xl ring-1 ring-slate-200 lg:grid-cols-[5fr_7fr]">
      {{-- Layanan utama: kolom penuh karena paling sering diajukan anggota --}}
      <article data-reveal class="flex flex-col bg-[#0b3a6e] p-8 text-white sm:p-12">
        <p class="text-6xl font-extrabold tabular-nums leading-none text-[#c9a227]">01</p>
        <h3 class="mt-8 text-4xl font-bold tracking-tight">{{ $featured['title'] }}</h3>
        <p class="mt-4 text-lg leading-8 text-slate-100">{{ $featured['description'] }}</p>

        <ul class="mt-8 divide-y divide-white/15 border-y border-white/15">
          @foreach($featured['points'] as $point)
          <li class="py-4 text-lg leading-7 text-white">{{ $point }}</li>
          @endforeach
        </ul>

        <a href="{{ route('register') }}"
          class="mt-10 inline-flex h-12 w-fit items-center justify-center rounded-md bg-[#c9a227] px-6 text-base font-semibold text-[#072845] transition hover:bg-[#e8d48b] lg:mt-auto">
          Daftar untuk mengajukan
        </a>
      </article>

      <div class="divide-y divide-slate-200 bg-white">
        @foreach($services as $service)
        <article data-reveal data-reveal-delay="{{ ($loop->index + 1) * 120 }}"
          class="group grid grid-cols-[3.75rem_1fr] gap-x-5 p-8 hover:bg-slate-50 sm:grid-cols-[5rem_1fr] sm:p-10">
          <p class="text-4xl font-extrabold tabular-nums leading-none text-[#9a7a12] sm:text-5xl">0{{ $loop->index + 2 }}</p>
          <div>
            <h3 class="text-2xl font-bold tracking-tight text-[#0b3a6e] sm:text-3xl">{{ $service['title'] }}</h3>
            <p class="mt-3 text-lg leading-8 text-slate-600">{{ $service['description'] }}</p>
          </div>
        </article>
        @endforeach
      </div>
    </div>
  </div>
</section>
