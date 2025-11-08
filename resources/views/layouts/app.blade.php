<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  @include('partials.head')

  <!-- Page Title -->
  <title>@yield('title', 'Koperasi Desa Merah Putih')</title>

  <!-- Custom Landing Page Styles -->
  <link rel="stylesheet" href="{{ asset('css/landing.css') }}">

  <!-- Additional Styles -->
  @stack('styles')
</head>

<body class="bg-white dark:bg-gray-900 transition-colors" x-data="landingPage">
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

  <!-- Scripts -->
  @fluxScripts
  <script src="{{ asset('js/landing.js') }}"></script>
  <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>

  <!-- Additional Scripts -->
  @stack('scripts')
</body>

</html>