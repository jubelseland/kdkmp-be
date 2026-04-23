@php
$services = [
[
'icon' => 'ic-banknotes.svg',
'title' => 'Simpan Pinjam',
'description' => 'Layanan simpanan dan pinjaman dengan bunga kompetitif dan proses cepat untuk membantu kebutuhan finansial anggota koperasi.'
],
[
'icon' => 'ic-shopping-bag.svg',
'title' => 'Marketplace Sembako',
'description' => 'Belanja kebutuhan pokok seperti sembako secara online dengan harga bersaing dan pengiriman cepat langsung ke rumah anggota.'
],
[
'icon' => 'ic-beaker.svg',
'title' => 'Marketplace Apotek',
'description' => 'Pesan dan beli produk kesehatan, obat-obatan, serta dapatkan layanan konsultasi dari apoteker secara online.'
],
[
'icon' => 'ic-tv.svg',
'title' => 'Point of Sales',
'description' => 'Solusi kasir digital untuk memudahkan transaksi bisnis usaha pengurus koperasi di berbagai bidang usaha.'
],
[
'icon' => 'ic-currency-dollar.svg',
'title' => 'Program Tabungan',
'description' => 'Beragam program tabungan khusus anggota untuk berbagai keperluan seperti haji, umroh, hingga kurban.'
],
[
'icon' => 'ic-truck.svg',
'title' => 'Logistik',
'description' => 'Layanan pengiriman dan distribusi barang untuk anggota, mendukung supply chain, dan usaha logistik koperasi secara efisien.'
],
];
@endphp

<div class="mx-auto max-w-7xl px-6 py-12 sm:py-16 lg:px-8" id="marketplace">
  <!-- Header -->
  <div class="mx-auto max-w-4xl text-center">
    <h2 class="text-base font-semibold leading-7 text-[#A72283] dark:text-purple-300">Layanan Lengkap</h2>
    <p class="mt-2 text-3xl font-bold tracking-tight text-gray-900 dark:text-white sm:text-4xl">
      Semua yang Anda butuhkan untuk kesejahteraan
    </p>
    <p class="mx-auto mt-6 max-w-2xl text-lg leading-8 text-gray-600 dark:text-gray-300 lg:max-w-xl">
      Koperasi umum di Kabupaten Tangerang menyediakan berbagai layanan mulai dari simpan pinjam, marketplace, hingga layanan kesehatan dan apotek untuk memenuhi kebutuhan anggota.
    </p>
  </div>

  <!-- Service Grid -->
  <div class="mx-auto mt-8 max-w-2xl sm:mt-10 lg:mt-12 lg:max-w-none">
    <dl class="grid max-w-xl grid-cols-1 gap-8 lg:max-w-none lg:grid-cols-3">
      @foreach($services as $service)
      <div class="group relative flex flex-col rounded-2xl p-8 overflow-hidden transition-all duration-500 ease-in-out hover:scale-105 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:border-transparent hover:shadow-2xl hover:-translate-y-2 cursor-pointer">
        <!-- Default Background -->
        <div class="absolute inset-0 bg-white dark:bg-gray-800 transition-opacity duration-500 group-hover:opacity-0"></div>

        <!-- Hover Background with Gradient & Decorative Elements -->
        <div class="absolute inset-0 bg-gradient-to-br from-[#A72283] to-purple-800 dark:from-purple-700 dark:to-purple-900 opacity-0 transition-opacity duration-500 group-hover:opacity-100">
          <!-- Decorative background elements -->
          <div class="absolute top-0 right-0 w-32 h-32 bg-white opacity-30 rounded-full blur-2xl transform translate-x-1/2 -translate-y-1/2"></div>
          <div class="absolute bottom-0 left-0 w-32 h-32 bg-white opacity-30 rounded-full blur-2xl transform -translate-x-1/2 translate-y-1/2"></div>
          <div class="absolute top-1/2 right-0 w-24 h-24 bg-white opacity-20 rounded-full translate-x-1/3 -translate-y-1/2"></div>
        </div>

        <!-- Content -->
        <div class="relative z-10">
          <dt class="flex items-center gap-x-3 text-base font-semibold leading-7 text-gray-900 dark:text-white transition-colors duration-500 group-hover:text-white">
            <div class="flex items-center justify-center w-12 h-12 rounded-xl bg-purple-50 dark:bg-purple-900/20 transition-all duration-500 group-hover:bg-white/90 group-hover:scale-110 group-hover:rotate-6">
              <img src="{{ asset('assets/icons/' . $service['icon']) }}"
                alt="{{ $service['title'] }}"
                loading="lazy"
                class="h-6 w-6 flex-none transition-all duration-500 group-hover:scale-110 group-hover:brightness-200" />
            </div>
            <span class="transition-transform duration-500 group-hover:translate-x-1">{{ $service['title'] }}</span>
          </dt>
          <dd class="mt-6 flex flex-auto flex-col text-base leading-7 text-gray-600 dark:text-gray-300 transition-colors duration-500 group-hover:text-white/90">
            <p class="flex-auto">{{ $service['description'] }}</p>

            <!-- Arrow indicator on hover -->
            <div class="mt-4 flex items-center gap-x-2 text-sm font-semibold opacity-0 transform translate-y-2 transition-all duration-500 group-hover:opacity-100 group-hover:translate-y-0">
              <span>Pelajari lebih lanjut</span>
              <svg class="h-4 w-4 transition-transform duration-300 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5L21 12m0 0l-7.5 7.5M21 12H3" />
              </svg>
            </div>
          </dd>
        </div>

        <!-- Shine effect on hover -->
        <div class="absolute inset-0 opacity-0 group-hover:opacity-100 transition-opacity duration-500">
          <div class="absolute inset-0 bg-gradient-to-r from-transparent via-white/10 to-transparent transform -translate-x-full group-hover:translate-x-full transition-transform duration-1000"></div>
        </div>
      </div>
      @endforeach
    </dl>
  </div>
</div>