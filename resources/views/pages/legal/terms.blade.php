@extends('layouts.app')

@section('title', 'Syarat & Ketentuan - SIMERAHPUTIH Diskum Kabupaten Tangerang')

@push('styles')
<link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
@endpush

@section('breadcrumb')
<nav class="bg-white dark:bg-gray-900 border-b border-gray-200 dark:border-gray-800 mt-20">
  <div class="mx-auto max-w-7xl px-6 lg:px-8 py-4">
    <ol class="flex items-center gap-x-2 text-sm">
      <li class="flex items-center gap-x-2">
        <a href="{{ route('home') }}" class="flex items-center gap-x-2 text-gray-500 dark:text-gray-400 hover:text-[#A72283] dark:hover:text-purple-300 transition-colors">
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
          </svg>
          <span>Beranda</span>
        </a>
        <svg class="h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
        </svg>
      </li>
      <li class="flex items-center gap-x-2">
        <span class="flex items-center gap-x-2 text-[#A72283] dark:text-purple-300 font-medium">
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125v-9M12 9v6m3-3H9" />
          </svg>
          <span>Syarat &amp; Ketentuan</span>
        </span>
      </li>
    </ol>
  </div>
</nav>
@endsection

@section('hero')
<section class="relative bg-gradient-to-br from-[#A72283] to-[#400D31] dark:from-[#A72283] dark:to-[#400D31] py-16 sm:py-20 lg:py-24 overflow-hidden">
  <div class="absolute inset-0">
    <div class="absolute top-0 right-0 w-96 h-96 bg-white opacity-20 rounded-full blur-3xl transform translate-x-1/2 -translate-y-1/2"></div>
    <div class="absolute bottom-0 left-0 w-96 h-96 bg-white opacity-20 rounded-full blur-3xl transform -translate-x-1/2 translate-y-1/2"></div>
    <div class="absolute bottom-0 right-0 w-96 h-96 bg-white opacity-15 rounded-full translate-x-1/3 translate-y-1/3"></div>
  </div>

  <div class="relative mx-auto max-w-7xl px-6 lg:px-8">
    <div class="mx-auto max-w-3xl text-center flex flex-col items-center">
      <div class="inline-flex items-center gap-x-2 rounded-full border border-white/30 bg-white/10 backdrop-blur-sm px-4 py-2 mb-6"
        data-aos="fade-down"
        data-aos-delay="100">
        <span class="relative flex h-2 w-2">
          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-white opacity-75"></span>
          <span class="relative inline-flex rounded-full h-2 w-2 bg-white"></span>
        </span>
        <span class="text-sm font-semibold text-white tracking-wide">KETENTUAN LAYANAN</span>
      </div>

      <h1 class="group relative text-4xl font-bold tracking-tight text-white sm:text-5xl lg:text-6xl mb-6 cursor-default"
        data-aos="fade-up"
        data-aos-delay="300">
        Syarat &amp; Ketentuan
        <span class="absolute bottom-0 left-0 w-full h-1 bg-purple-300 dark:bg-purple-400 scale-x-0 group-hover:scale-x-100 transition-transform duration-500 origin-left"></span>
      </h1>

      <p class="text-lg leading-8 text-purple-50 sm:text-xl"
        data-aos="fade-up"
        data-aos-delay="500">
        Ketentuan penggunaan situs web dan aplikasi mobile portal koperasi
      </p>
    </div>
  </div>

  <div class="absolute bottom-0 left-0 right-0">
    <svg class="w-full h-16 sm:h-20 lg:h-24 text-white dark:text-gray-900" viewBox="0 0 1440 120" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="none">
      <path d="M0,64L80,58.7C160,53,320,43,480,48C640,53,800,75,960,80C1120,85,1280,75,1360,69.3L1440,64L1440,120L1360,120C1280,120,1120,120,960,120C800,120,640,120,480,120C320,120,160,120,80,120L0,120Z" fill="currentColor" />
    </svg>
  </div>
</section>
@endsection

@section('content')
<div class="bg-gray-50 dark:bg-gray-900 py-12">
  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <div class="max-w-4xl mx-auto">
      <article class="bg-white dark:bg-gray-800 rounded-2xl shadow-lg overflow-hidden" data-aos="fade-up">
        <div class="px-6 sm:px-8 pt-8 pb-2">
          <p class="text-sm text-gray-500 dark:text-gray-400">Terakhir diperbarui: 14 April 2026</p>
        </div>
        <div class="px-6 sm:px-8 pb-10">
          <div class="prose prose-lg dark:prose-invert max-w-none prose-headings:text-gray-900 dark:prose-headings:text-white prose-a:text-[#A72283] dark:prose-a:text-purple-300">
            <p>
              Syarat &amp; Ketentuan (&quot;S&amp;K&quot;) ini mengatur penggunaan situs web dan aplikasi mobile <strong>SIMERAHPUTIH Diskum Kabupaten Tangerang</strong> (selanjutnya &quot;Layanan&quot;) yang diselenggarakan oleh Dinas Koperasi &amp; UMKM Kabupaten Tangerang dan/atau pihak yang ditunjuk (selanjutnya &quot;Kami&quot;).
            </p>
            <p>
              Dengan mengunduh aplikasi dari toko aplikasi (misalnya Google Play) dan/atau mengakses Layanan, Anda menyatakan telah membaca, memahami, dan menyetujui S&amp;K ini serta Kebijakan Privasi yang berlaku.
            </p>

            <h2>1. Deskripsi layanan</h2>
            <p>
              Layanan menyediakan saluran informasi dan fitur pendukung kegiatan koperasi sesuai kemampuan sistem yang tersedia, antara lain autentikasi pengguna, konten informasi, dan modul operasional sebagaimana ditampilkan di aplikasi atau situs. Fitur dapat berkembang atau diubah sewaktu-waktu tanpa mengurangi pemberitahuan wajar bila diperlukan.
            </p>

            <h2>2. Akun pengguna</h2>
            <ul>
              <li>Anda bertanggung jawab atas kerahasiaan kredensial akun dan aktivitas yang terjadi dalam akun Anda.</li>
              <li>Data pendaftaran harus akurat dan diperbarui sesuai kondisi terbaru.</li>
              <li>Kami dapat menangguhkan atau menutup akun jika terdapat indikasi pelanggaran hukum, penyalahgunaan, atau risiko keamanan.</li>
            </ul>

            <h2>3. Kewajiban pengguna</h2>
            <p>Anda setuju untuk tidak:</p>
            <ul>
              <li>Menggunakan Layanan untuk tujuan melanggar hukum atau merugikan pihak lain;</li>
              <li>Mengganggu, meretas, atau mencoba mengakses sistem di luar izin;</li>
              <li>Mengunggah konten berbahaya, menyesatkan, atau melanggar hak kekayaan intelektual pihak ketiga;</li>
              <li>Merekayasa balik (reverse engineer) aplikasi melebihi yang diizinkan hukum yang berlaku.</li>
            </ul>

            <h2>4. Kekayaan intelektual</h2>
            <p>
              Nama, logo, tampilan antarmuka, dan materi yang disediakan Kami dilindungi oleh hukum yang berlaku. Penggunaan di luar lisensi terbatas untuk akses pribadi atau sebagaimana diizinkan secara tegas dilarang tanpa persetujuan tertulis.
            </p>

            <h2>5. Konten pihak ketiga dan tautan</h2>
            <p>
              Layanan dapat menampilkan tautan atau layanan pihak ketiga. Kami tidak bertanggung jawab atas kebijakan privasi atau konten situs pihak ketiga; penggunaan layanan tersebut sepenuhnya menjadi tanggung jawab Anda.
            </p>

            <h2>6. Ketersediaan dan pembaruan</h2>
            <p>
              Kami berupaya menjaga ketersediaan Layanan, namun tidak menjamin operasi bebas gangguan. Pemeliharaan, pembaruan, atau kegagalan infrastruktur dapat menyebabkan gangguan sementara. Versi aplikasi di Play Store dapat diperbarui; pengguna disarankan menggunakan versi terbaru.
            </p>

            <h2>7. Batasan tanggung jawab</h2>
            <p>
              Sejauh diizinkan oleh hukum yang berlaku di Republik Indonesia, Layanan disediakan &quot;sebagaimana adanya&quot;. Kami tidak bertanggung jawab atas kerugian tidak langsung, kehilangan data, atau kerugian khusus yang timbul dari penggunaan atau ketidakmampuan menggunakan Layanan, kecuali disebabkan kelalaian berat yang secara tegas diwajibkan hukum.
            </p>

            <h2>8. Penghentian</h2>
            <p>
              Anda dapat berhenti menggunakan Layanan kapan saja dengan menghapus aplikasi atau menutup akun sesuai prosedur yang ada. Kami dapat menghentikan atau membatasi akses jika S&amp;K dilanggar atau atas alasan hukum dan keamanan.
            </p>

            <h2>9. Hukum yang berlaku</h2>
            <p>
              S&amp;K ini tunduk pada hukum Negara Republik Indonesia. Sengketa akan diselesaikan terlebih dahulu melalui musyawarah mufakat; jika tidak tercapai, diselesaikan melalui badan peradilan yang berwenang di Indonesia sesuai ketentuan perundang-undangan.
            </p>

            <h2>10. Perubahan ketentuan</h2>
            <p>
              Kami dapat mengubah S&amp;K ini. Tanggal &quot;Terakhir diperbarui&quot; di atas akan direvisi dan, bila perubahan bersifat material, kami dapat memberi pemberitahuan melalui Layanan. Penggunaan berkelanjutan setelah perubahan berlaku menandakan persetujuan Anda.
            </p>

            <h2>11. Kontak</h2>
            <p>
              Pertanyaan terkait S&amp;K ini dapat diajukan melalui kanal kontak resmi pada situs atau:
            </p>
            <p>
              <strong>Dinas Koperasi &amp; UMKM Kabupaten Tangerang</strong><br>
              Gedung Usaha-Usaha Daerah (GUD), Jl. Atik Soewardi No.1, Kadu Agung, Kec. Tigaraksa, Kabupaten Tangerang, Banten 15720
            </p>

            <p class="pt-4 border-t border-gray-200 dark:border-gray-700 not-prose">
              <a href="{{ route('privacy.policy') }}" class="font-semibold text-[#A72283] dark:text-purple-300 hover:underline">Lihat Kebijakan Privasi</a>
            </p>
          </div>
        </div>
      </article>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>
  AOS.init({ duration: 800, easing: 'ease-in-out', once: true, mirror: false });
</script>
@endpush
