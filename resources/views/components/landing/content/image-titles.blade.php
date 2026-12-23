@php
$misi = [
    'Menyediakan simpan pinjam yang sehat dan mudah diakses anggota.',
    'Mengembangkan usaha pengadaan, kendaraan, dan layanan pendukung sesuai kebutuhan anggota.',
    'Menjaga tata kelola yang terbuka melalui pelaporan kepada pengurus, pengawas, dan anggota.',
];
@endphp

<section id="tentang" class="relative isolate overflow-hidden bg-[#eaf1f9] pb-0 pt-16 sm:pt-24">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -right-28 top-10 w-[30rem] opacity-[0.13]" aria-hidden="true">

  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <div data-reveal class="max-w-3xl">
      <p class="text-base font-semibold leading-7 text-[#1a5fad]">Tentang Kami & Transparansi</p>
      <h2 class="mt-2 text-pretty text-4xl font-semibold tracking-tight text-[#0b3a6e] sm:text-5xl">
        Koperasi pegawai yang melayani ASN Provinsi Banten
      </h2>
      <p class="mt-6 text-xl leading-8 text-slate-700">
        KPRI KORPRI Banten adalah koperasi pegawai Republik Indonesia di lingkungan Pemerintah Provinsi Banten. Kami mengelola layanan anggota secara resmi dan dapat dipertanggungjawabkan kepada rapat anggota.
      </p>
    </div>

    <div class="mt-14 grid gap-4 lg:grid-cols-12 lg:gap-5">
      {{-- Visi --}}
      <div data-reveal class="relative isolate overflow-hidden rounded-2xl bg-[#0b3a6e] p-8 text-white sm:p-10 lg:col-span-7">
        <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
          class="pointer-events-none absolute -bottom-20 -right-16 -z-10 w-[22rem] max-w-none opacity-60">
        <h3 class="text-base font-semibold uppercase tracking-wider text-[#e8d48b]">Visi</h3>
        <p class="mt-4 max-w-2xl text-2xl font-semibold leading-9 sm:text-3xl sm:leading-10">
          Menjadi koperasi pegawai yang andal dalam meningkatkan kesejahteraan anggota ASN di Provinsi Banten melalui layanan yang modern dan transparan.
        </p>
      </div>

      {{-- Foto kegiatan: tinggi penuh di sisi kanan dua kotak teks --}}
      <figure data-reveal data-reveal-delay="100" class="overflow-hidden rounded-2xl bg-slate-100 lg:col-span-5 lg:row-span-2">
        <img
          alt="Pembacaan naskah pada pengukuhan pengurus KORPRI"
          src="{{ asset('assets/images/pengukuhan-pembacaan-naskah.webp') }}"
          width="900" height="1000"
          class="aspect-[4/3] size-full object-cover lg:aspect-auto"
          loading="lazy">
      </figure>

      {{-- Misi --}}
      <div data-reveal data-reveal-delay="50" class="rounded-2xl bg-white p-8 ring-1 ring-[#cfdced] sm:p-10 lg:col-span-7">
        <h3 class="text-base font-semibold uppercase tracking-wider text-[#8a6d10]">Misi</h3>
        <ol class="mt-5 space-y-5">
          @foreach($misi as $item)
          <li class="flex gap-4">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-[#0b3a6e] text-base font-bold text-white">{{ $loop->iteration }}</span>
            <p class="text-lg leading-8 text-slate-800">{{ $item }}</p>
          </li>
          @endforeach
        </ol>
      </div>

      <figure data-reveal class="overflow-hidden rounded-2xl bg-slate-100 lg:col-span-4">
        <img
          alt="Pengurus KORPRI berfoto bersama usai pengukuhan"
          src="{{ asset('assets/images/pengukuhan-pengurus-berfoto.webp') }}"
          width="900" height="700"
          class="aspect-[4/3] size-full object-cover lg:aspect-auto"
          loading="lazy">
      </figure>

      {{-- Legalitas dan tautan ke struktur organisasi --}}
      <div data-reveal data-reveal-delay="100" class="relative isolate flex flex-col justify-between gap-6 overflow-hidden rounded-2xl bg-[#0b3a6e] p-8 text-white sm:p-10 lg:col-span-8">
        <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
          class="pointer-events-none absolute -bottom-24 -right-20 -z-10 w-[22rem] max-w-none opacity-60">
        <div>
          <h3 class="text-2xl font-bold tracking-tight">Legalitas & struktur</h3>
          <p class="mt-3 max-w-3xl text-lg leading-8 text-slate-100">
            Koperasi berbadan hukum dan menjalankan Rapat Anggota Tahunan (RAT). Ringkasan struktur pengurus (ketua, sekretaris, bendahara) serta pengawas diumumkan melalui kanal resmi koperasi. Dokumen legalitas lengkap dapat diminta di sekretariat.
          </p>
          <p class="mt-3 max-w-3xl text-base leading-7 text-slate-300">
            Nomor badan hukum dan daftar pengurus aktif akan ditampilkan di sini setelah dokumen resmi disediakan.
          </p>
        </div>
        <a href="{{ route('tentang.struktur') }}"
          class="inline-flex h-12 w-fit items-center justify-center rounded-md bg-[#c9a227] px-6 text-base font-semibold text-[#072845] transition hover:bg-[#e8d48b]">
          Lihat struktur organisasi
        </a>
      </div>
    </div>
  </div>

  {{-- Pita batik penuh lebar sebagai transisi ke bagian putih di bawahnya: separuh atas biru muda, separuh bawah putih --}}
  <div class="mt-12 bg-gradient-to-b from-[#eaf1f9] from-50% to-white to-50% sm:mt-16">
    <x-landing.ornament.batik-band variant="2" :fade="false" class="h-16 sm:h-24" />
  </div>
</section>
