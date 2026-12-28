<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  @include('partials.head', ['withoutTitle' => true])

  <!-- Page Title -->
  <title>@yield('title', 'Portal Koperasi Umum Kabupaten Tangerang')</title>

  <!-- Custom Landing Page Styles & Scripts -->
  @vite(['resources/css/landing.css', 'resources/js/landing.js'])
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

  <!-- Scripts -->
  @fluxScripts
  {{-- Alpine sudah dibawa Livewire; jangan memuatnya lagi dari CDN --}}
  @livewireScripts

  <!-- Additional Scripts -->
  @stack('scripts')
</body>

</html>