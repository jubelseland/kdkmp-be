@extends('layouts.app')

@section('title', 'Kebijakan Privasi - SIMERAHPUTIH Diskum Kabupaten Tangerang')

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
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.623 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
          </svg>
          <span>Kebijakan Privasi</span>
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
        <span class="text-sm font-semibold text-white tracking-wide">PERLINDUNGAN DATA</span>
      </div>

      <h1 class="group relative text-4xl font-bold tracking-tight text-white sm:text-5xl lg:text-6xl mb-6 cursor-default"
        data-aos="fade-up"
        data-aos-delay="300">
        Kebijakan Privasi
        <span class="absolute bottom-0 left-0 w-full h-1 bg-purple-300 dark:bg-purple-400 scale-x-0 group-hover:scale-x-100 transition-transform duration-500 origin-left"></span>
      </h1>

      <p class="text-lg leading-8 text-purple-50 sm:text-xl"
        data-aos="fade-up"
        data-aos-delay="500">
        Bagaimana kami mengumpulkan, menggunakan, dan melindungi informasi Anda di situs web dan aplikasi mobile kami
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
              Kebijakan Privasi ini menjelaskan bagaimana <strong>SIMERAHPUTIH Diskum Kabupaten Tangerang</strong> (selanjutnya disebut &quot;Kami&quot;) mengumpulkan, menggunakan, mengungkapkan, dan melindungi informasi pribadi Anda ketika Anda mengakses situs web resmi dan/atau aplikasi mobile terkait layanan koperasi (selanjutnya secara bersama disebut &quot;Layanan&quot;).
            </p>
            <p>
              Dengan menggunakan Layanan, Anda dianggap telah membaca dan memahami Kebijakan Privasi ini. Jika Anda tidak setuju dengan ketentuan ini, mohon untuk tidak menggunakan Layanan.
            </p>

            <h2>1. Ruang lingkup</h2>
            <p>
              Kebijakan ini berlaku untuk pengguna situs web, pengguna aplikasi mobile yang tersedia di Google Play Store (dan platform distribusi lain bila ada), serta layanan terkait yang disediakan melalui akun pengguna yang terdaftar.
            </p>

            <h2>2. Informasi yang kami kumpulkan</h2>
            <p>Kami dapat mengumpulkan jenis data berikut, sesuai dengan fitur yang Anda gunakan:</p>
            <ul>
              <li><strong>Data akun:</strong> nama, alamat surel (email), nomor telepon, dan kredensial autentikasi yang Anda berikan saat mendaftar atau login.</li>
              <li><strong>Data profil koperasi/organisasi:</strong> informasi yang relevan dengan keanggotaan atau operasional koperasi sesuai formulir di Layanan.</li>
              <li><strong>Data transaksi dan layanan:</strong> riwayat pesanan, pembayaran, atau aktivitas layanan yang memproses melalui sistem kami.</li>
              <li><strong>Data teknis dan perangkat:</strong> alamat IP, jenis perangkat, versi sistem operasi, jenis browser, pengidentifikasi aplikasi, serta log diagnostik untuk keamanan dan peningkatan kinerja aplikasi.</li>
              <li><strong>Lokasi (opsional):</strong> jika Anda memberikan izin di perangkat, kami dapat memproses data lokasi kasar atau presisi untuk fitur peta, penjemputan, atau layanan berbasis wilayah.</li>
            </ul>

            <h2>3. Dasar dan tujuan pemrosesan</h2>
            <p>Data diproses untuk tujuan yang wajar dan sah, termasuk:</p>
            <ul>
              <li>Menyediakan, mengoperasikan, dan meningkatkan Layanan;</li>
              <li>Autentikasi, keamanan akun, pencegahan penipuan, dan pemenuhan kewajiban hukum;</li>
              <li>Komunikasi penting terkait akun, layanan, atau pembaruan kebijakan;</li>
              <li>Analitis agregat (tanpa mengidentifikasi individu bila memungkinkan) untuk memahami pola penggunaan dan kinerja aplikasi.</li>
            </ul>

            <h2>4. Pembagian informasi kepada pihak ketiga</h2>
            <p>
              Kami tidak menjual data pribadi Anda. Kami dapat membagikan data kepada penyedia layanan yang membantu operasional (misalnya hosting, surel, pemrosesan pembayaran, atau peta) dengan perjanjian kerahasiaan dan hanya sejumlah yang diperlukan. Kami dapat mengungkapkan informasi jika diwajibkan oleh peraturan perundang-undangan atau perintah yang berwenang.
            </p>

            <h2>5. Penyimpanan dan keamanan</h2>
            <p>
              Kami menerapkan langkah teknis dan organisasi yang wajar untuk melindungi data dari akses tidak sah, kehilangan, atau penyalahgunaan. Namun, tidak ada metode transmisi melalui internet yang sepenuhnya aman; penggunaan Layanan tetap atas risiko Anda sejauh diizinkan hukum.
            </p>

            <h2>6. Hak Anda</h2>
            <p>Sesuai perkembangan peraturan perlindungan data di Indonesia, Anda dapat memiliki hak untuk:</p>
            <ul>
              <li>Mengakses dan memperbarui data pribadi melalui pengaturan akun atau menghubungi kami;</li>
              <li>Meminta penghapusan atau pembatasan pemrosesan dalam ketentuan yang berlaku;</li>
              <li>Menarik persetujuan tertentu (seperti notifikasi atau lokasi) melalui pengaturan perangkat atau aplikasi.</li>
            </ul>

            <h2>7. Anak-anak</h2>
            <p>
              Layanan ini ditujukan untuk pengguna dewasa atau sesuai ketentuan usia minimum penggunaan akun. Kami tidak secara sengaja mengumpulkan data dari anak di bawah umur tanpa persetujuan orang tua atau wali sebagaimana diwajibkan hukum.
            </p>

            <h2>8. Perubahan kebijakan</h2>
            <p>
              Kami dapat memperbarui Kebijakan Privasi ini sewaktu-waktu. Perubahan material akan diumumkan melalui Layanan (misalnya pemberitahuan di aplikasi atau pembaruan tanggal di halaman ini). Penggunaan berkelanjutan setelah perubahan berarti Anda menerima kebijakan yang diperbarui.
            </p>

            <h2>9. Kontak</h2>
            <p>
              Untuk pertanyaan terkait privasi atau pemrosesan data pribadi, Anda dapat menghubungi kami melalui kanal resmi yang tercantum pada situs (bagian kontak) atau kantor:
            </p>
            <p>
              <strong>Dinas Koperasi &amp; UMKM Kabupaten Tangerang</strong><br>
              Gedung Usaha-Usaha Daerah (GUD), Jl. Atik Soewardi No.1, Kadu Agung, Kec. Tigaraksa, Kabupaten Tangerang, Banten 15720
            </p>

            <p class="pt-4 border-t border-gray-200 dark:border-gray-700 not-prose">
              <a href="{{ route('terms.of.service') }}" class="font-semibold text-[#A72283] dark:text-purple-300 hover:underline">Lihat Syarat &amp; Ketentuan</a>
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
