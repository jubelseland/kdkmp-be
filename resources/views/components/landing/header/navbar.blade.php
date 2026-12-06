@props(['scrolled' => false])
@php
$isHomePage = request()->routeIs('home', 'layanan', 'tentang', 'kontak');
$linkOnDark = 'text-white hover:text-[#e8d48b]';
$linkOnLight = 'text-[#0b3a6e] hover:text-[#1a5fad]';
$defaultLink = $isHomePage ? $linkOnDark : $linkOnLight;
@endphp

<header class="fixed left-0 right-0 z-50 transition-all duration-300"
  :style="`top: ${scrolled || heroScrolled ? 0 : bannerHeight}px`"
  :class="scrolled
    ? 'bg-white/95 backdrop-blur-md shadow-md'
    : (heroScrolled ? 'bg-[#072845]/90 backdrop-blur-md shadow-lg shadow-black/20' : 'bg-transparent')">
  <nav class="flex items-center justify-between p-6 lg:px-8" aria-label="Navigasi utama">
    <div class="flex lg:flex-1">
      <a href="{{ route('home') }}" class="-m-1.5 flex items-center gap-3 p-1.5">
        <img src="{{ asset('assets/logos/logo-koperasi.png') }}"
          alt="Logo KPRI KORPRI Banten"
          width="160" height="160"
          class="h-11 w-auto sm:h-12">
        <span
          class="hidden text-left text-sm font-bold leading-tight sm:block {{ $defaultLink }}"
          :class="scrolled ? '!text-[#0b3a6e]' : ''">
          KPRI KORPRI<br class="hidden xl:inline"> Banten
        </span>
      </a>
    </div>

    <div class="flex lg:hidden">
      <button type="button"
        class="-m-2.5 inline-flex items-center justify-center rounded-md p-2.5 transition-colors {{ $isHomePage ? 'text-white hover:bg-white/10' : 'text-slate-700 hover:bg-slate-100' }}"
        :class="scrolled ? '!text-slate-700 hover:!bg-slate-100' : ''"
        @click="mobileMenuOpen = !mobileMenuOpen">
        <span class="sr-only">Buka menu</span>
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
        </svg>
      </button>
    </div>

    <div class="hidden lg:flex lg:gap-x-8 xl:gap-x-10">
      <a href="{{ route('home') }}"
        class="relative text-base font-semibold leading-6 transition-colors {{ request()->routeIs('home') ? 'text-[#c9a227]' : $defaultLink }}"
        :class="scrolled ? '!text-[#0b3a6e] hover:!text-[#1a5fad]' : ''">
        Beranda
        @if(request()->routeIs('home'))
        <span class="absolute -bottom-1 left-0 h-0.5 w-full bg-[#c9a227]"></span>
        @endif
      </a>
      <a href="{{ route('layanan') }}"
        class="relative text-base font-semibold leading-6 transition-colors {{ request()->routeIs('layanan') ? 'text-[#c9a227]' : $defaultLink }}"
        :class="scrolled ? '!text-[#0b3a6e] hover:!text-[#1a5fad]' : ''">
        Layanan
      </a>
      <a href="{{ route('tentang') }}"
        class="relative text-base font-semibold leading-6 transition-colors {{ request()->routeIs('tentang') ? 'text-[#c9a227]' : $defaultLink }}"
        :class="scrolled ? '!text-[#0b3a6e] hover:!text-[#1a5fad]' : ''">
        Tentang Kami
      </a>
      <a href="{{ route('kontak') }}"
        class="relative text-base font-semibold leading-6 transition-colors {{ request()->routeIs('kontak') ? 'text-[#c9a227]' : $defaultLink }}"
        :class="scrolled ? '!text-[#0b3a6e] hover:!text-[#1a5fad]' : ''">
        Kontak
      </a>
    </div>

    <div class="hidden lg:flex lg:flex-1 lg:items-center lg:justify-end lg:gap-x-4">
      @auth
      <a href="{{ route('dashboard') }}"
        class="text-base font-semibold leading-6 transition-colors {{ $defaultLink }}"
        :class="scrolled ? '!text-[#0b3a6e] hover:!text-[#1a5fad]' : ''">
        Dashboard
      </a>
      @else
      <a href="{{ route('login') }}"
        class="text-base font-semibold leading-6 transition-colors {{ $defaultLink }}"
        :class="scrolled ? '!text-[#0b3a6e] hover:!text-[#1a5fad]' : ''">
        Masuk
      </a>
      <a href="{{ route('register') }}"
        class="rounded-md bg-[#c9a227] px-4 py-2 text-base font-semibold text-[#072845] shadow-sm transition-colors hover:bg-[#e8d48b] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c9a227]">
        Daftar
      </a>
      @endauth
    </div>
  </nav>
</header>
