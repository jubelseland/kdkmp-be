<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
  @include('partials.head', ['withoutTitle' => true, 'hubIcons' => true, 'forceLightMode' => true])

  @php
    $seoTitle = trim($__env->yieldContent('title')) ?: 'Koperasi Hub';
    $seoDescription = trim($__env->yieldContent('meta_description'))
      ?: 'Koperasi Hub, satu pintu digital untuk koperasi desa, kelurahan, dan umum di seluruh Indonesia.';
    $seoImage = trim($__env->yieldContent('og_image')) ?: asset('assets/images/og-hub.jpg');
  @endphp
  <title>{{ $seoTitle }}</title>
  <meta name="description" content="{{ $seoDescription }}">
  <meta name="theme-color" content="#2872c8">
  <link rel="canonical" href="{{ url()->current() }}">
  <meta property="og:locale" content="id_ID">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="Koperasi Hub">
  <meta property="og:title" content="{{ $seoTitle }}">
  <meta property="og:description" content="{{ $seoDescription }}">
  <meta property="og:url" content="{{ url()->current() }}">
  <meta property="og:image" content="{{ $seoImage }}">
  <meta name="twitter:card" content="summary_large_image">
  @stack('meta')

  @vite(['resources/css/landing.css', 'resources/js/landing.js'])
  <script>
    (function () {
      var root = document.documentElement;
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      root.classList.add('js-reveal');
      setTimeout(function () { if (!window.__revealReady) root.classList.remove('js-reveal'); }, 4000);
    })();
  </script>
  @livewireStyles
  @stack('styles')
</head>

<body class="bg-[#f3f8fe] text-slate-800 antialiased" x-data="{ scrolled: false, menu: false }"
  @scroll.window="scrolled = window.scrollY > 8">
  <x-hub.navbar :portal="$portal ?? null" />

  @yield('content')

  <x-hub.footer :portal="$portal ?? null" />

  @livewireScripts
  @stack('scripts')
</body>

</html>
