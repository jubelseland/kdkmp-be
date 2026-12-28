<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  @include('partials.head', ['withoutTitle' => true, 'forceLightMode' => true])

  @php
    $seoTitle = trim($__env->yieldContent('title')) ?: 'KPRI KORPRI Banten';
    $seoDescription = trim($__env->yieldContent('meta_description'))
      ?: 'KPRI KORPRI Banten — koperasi pegawai ASN Provinsi Banten untuk simpan pinjam, pengadaan, kendaraan, dan layanan anggota.';
    $seoUrl = url()->current();
    $seoImage = trim($__env->yieldContent('og_image')) ?: asset('assets/images/og-kpri.jpg');
    $seoType = trim($__env->yieldContent('og_type')) ?: 'website';
    $seoRobots = trim($__env->yieldContent('robots')) ?: 'index,follow,max-image-preview:large';
    $orgSchema = [
      '@context' => 'https://schema.org',
      '@graph' => [
        [
          '@type' => 'Organization',
          '@id' => url('/').'#organisasi',
          'name' => 'KPRI KORPRI Banten',
          'description' => 'Koperasi pegawai Republik Indonesia di lingkungan Pemerintah Provinsi Banten.',
          'url' => url('/'),
          'logo' => asset('assets/logos/logo-digikop-512.png'),
          'telephone' => '+62-254-7823993',
          'contactPoint' => [['@type' => 'ContactPoint', 'telephone' => '+62-811-8809-2890', 'contactType' => 'customer service', 'areaServed' => 'ID', 'availableLanguage' => 'id']],
          'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => 'Jl. Raya Petir, Kelurahan Cilaku, Kecamatan Curug',
            'addressLocality' => 'Kota Serang',
            'addressRegion' => 'Banten',
            'postalCode' => '42171',
            'addressCountry' => 'ID',
          ],
        ],
        ['@type' => 'WebSite', 'name' => 'KPRI KORPRI Banten', 'url' => url('/'), 'inLanguage' => 'id-ID', 'publisher' => ['@id' => url('/').'#organisasi']],
      ],
    ];
  @endphp

  <title>{{ $seoTitle }}</title>
  <meta name="description" content="{{ $seoDescription }}">
  <meta name="theme-color" content="#0b3a6e">
  <link rel="canonical" href="{{ $seoUrl }}">
  <meta name="robots" content="{{ $seoRobots }}">
  <meta property="og:locale" content="id_ID">
  <meta property="og:type" content="{{ $seoType }}">
  <meta property="og:site_name" content="KPRI KORPRI Banten">
  <meta property="og:title" content="{{ $seoTitle }}">
  <meta property="og:description" content="{{ $seoDescription }}">
  <meta property="og:url" content="{{ $seoUrl }}">
  <meta property="og:image" content="{{ $seoImage }}">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="KPRI KORPRI Banten, koperasi pegawai ASN Provinsi Banten">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="{{ $seoTitle }}">
  <meta name="twitter:description" content="{{ $seoDescription }}">
  <meta name="twitter:image" content="{{ $seoImage }}">
  <script type="application/ld+json">{!! json_encode($orgSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
  @stack('meta')

  {{-- Keadaan awal animasi muncul dipasang sebelum cat pertama; dilepas bila JS tidak siap dalam 4 detik --}}
  <script>
    (function () {
      var root = document.documentElement;
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      root.classList.add('js-reveal');
      setTimeout(function () { if (!window.__revealReady) root.classList.remove('js-reveal'); }, 4000);
    })();
  </script>

  <!-- Custom Landing Page Styles & Scripts -->
  @vite(['resources/css/brands/digikop/landing.css', 'resources/js/brands/digikop/landing.js'])
  @livewireStyles

  <!-- Additional Styles -->
  @stack('styles')
</head>

<body class="bg-white transition-colors" x-data="landingPage">
  <!-- Header -->
  @include('components.landing.header.navbar')
  @include('components.landing.header.mobile-menu')

  <!-- Breadcrumb (Optional) -->
  @yield('breadcrumb')

  <!-- Hero Header (Optional) -->
  @yield('hero')

  <!-- Main Content -->
  @yield('content')

  <!-- Footer -->
  @include('components.landing.footer.main')

  <x-landing.audio.background />

  <!-- Scripts -->
  {{-- Alpine sudah dibawa Livewire; jangan memuatnya lagi dari CDN --}}
  @livewireScripts

  <!-- Additional Scripts -->
  @stack('scripts')
</body>

</html>