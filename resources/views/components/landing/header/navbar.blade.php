@props(['scrolled' => false])
@php($isHomePage = request()->routeIs('home'))

<header class="fixed left-0 right-0 z-50 transition-all duration-300"
  :style="`top: ${scrolled ? 0 : bannerHeight}px`"
  :class="scrolled ? 'bg-white/95 backdrop-blur-md shadow-md' : 'bg-transparent'">
  <nav class="flex items-center justify-between p-6 lg:px-8" aria-label="Global">
    <!-- Logo -->
    <div class="flex lg:flex-1">
      <a href="{{ route('home') }}" class="-m-1.5 p-1.5 flex items-center gap-2">
        <img src="{{ asset('assets/logos/logo-navbar.webp') }}"
          alt="Portal Koperasi Umum Kabupaten Tangerang"
          width="804" height="160"
          class="h-12 w-auto sm:h-16 lg:h-12 xl:h-16">
      </a>
    </div>

    <!-- Mobile menu button -->
    <div class="flex lg:hidden">
      <button type="button"
        class="-m-2.5 inline-flex items-center justify-center rounded-md p-2.5 transition-colors"
        :class="scrolled ? 'text-gray-700 hover:bg-gray-100' : '{{ $isHomePage ? 'text-white hover:bg-white/10' : 'text-gray-700 hover:bg-gray-100' }}'"
        @click="mobileMenuOpen = !mobileMenuOpen">
        <span class="sr-only">Buka menu</span>
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
        </svg>
      </button>
    </div>

    <!-- Desktop Navigation -->
    <div class="hidden lg:flex lg:gap-x-6 xl:gap-x-12">
      <a href="{{ route('home') }}" class="relative text-base font-semibold leading-6 transition-colors {{ request()->routeIs('home') ? 'text-[#A72283]' : '' }}"
        :class="scrolled ? 'text-[#A72283] hover:text-purple-800' : '{{ $isHomePage ? 'text-white hover:text-purple-200' : 'text-[#A72283] hover:text-purple-800' }}'">
        Beranda
        @if(request()->routeIs('home'))
        <span class="absolute -bottom-1 left-0 w-full h-0.5" :class="scrolled ? 'bg-[#A72283]' : '{{ $isHomePage ? 'bg-white' : 'bg-[#A72283]' }}'"></span>
        @endif
      </a>
      <a href="{{ route('home') }}#tentang"
        class="text-base font-semibold leading-6 transition-colors"
        :class="scrolled ? '!text-[#A72283] hover:!text-purple-800' : '{{ $isHomePage ? 'text-white hover:text-purple-200' : 'text-[#A72283] hover:text-purple-800' }}'">
        Tentang Kami
      </a>
      <a href="{{ route('home') }}#layanan"
        class="text-base font-semibold leading-6 transition-colors"
        :class="scrolled ? '!text-[#A72283] hover:!text-purple-800' : '{{ $isHomePage ? 'text-white hover:text-purple-200' : 'text-[#A72283] hover:text-purple-800' }}'">
        Layanan
      </a>
      <a href="{{ route('news.index') }}" class="relative text-base font-semibold leading-6 transition-colors {{ request()->routeIs('news.*') ? 'text-[#A72283]' : '' }}"
        :class="scrolled ? 'text-[#A72283] hover:text-purple-800' : '{{ $isHomePage ? 'text-white hover:text-purple-200' : 'text-[#A72283] hover:text-purple-800' }}'">
        Berita
        @if(request()->routeIs('news.*'))
        <span class="absolute -bottom-1 left-0 w-full h-0.5" :class="scrolled ? 'bg-[#A72283]' : '{{ $isHomePage ? 'bg-white' : 'bg-[#A72283]' }}'"></span>
        @endif
      </a>
    </div>

    <!-- Desktop Actions -->
    <div class="hidden lg:flex lg:flex-1 lg:items-center lg:justify-end lg:gap-x-4">
      @auth
      <a href="{{ route('dashboard') }}"
        class="text-base font-semibold leading-6 transition-colors {{ $isHomePage ? 'text-white hover:text-purple-200' : 'text-[#A72283] hover:text-purple-700' }}"
        :class="scrolled ? '!text-[#A72283] hover:!text-purple-700' : ''">
        Dashboard <span aria-hidden="true">&rarr;</span>
      </a>
      @else
      <a href="{{ route('onboarding') }}"
        class="text-base font-semibold leading-6 transition-colors"
        :class="scrolled ? '!text-[#A72283] hover:!text-purple-700' : '{{ $isHomePage ? 'text-white hover:text-purple-200' : 'text-[#A72283] hover:text-purple-700' }}'">
        Masuk <span aria-hidden="true">&rarr;</span>
      </a>
      <a href="{{ route('onboarding') }}"
        class="rounded-md bg-[#A72283] px-4 py-2 text-base font-semibold text-white shadow-sm hover:bg-[#400D31] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#400D31] transition-colors">
        Daftar
      </a>
      @endauth
    </div>
  </nav>
</header>