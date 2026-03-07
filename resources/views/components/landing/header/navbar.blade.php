@props(['scrolled' => false])

<header class="fixed left-0 right-0 z-50 transition-all duration-300"
  :style="`top: ${scrolled ? 0 : bannerHeight}px`"
  :class="scrolled ? 'bg-white/95 dark:bg-gray-900/95 backdrop-blur-md shadow-md' : 'bg-transparent'">
  <nav class="flex items-center justify-between p-6 lg:px-8" aria-label="Global">
    <!-- Logo -->
    <div class="flex lg:flex-1">
      <a href="{{ route('home') }}" class="-m-1.5 p-1.5 flex items-center gap-2">
        <img src="{{ asset('assets/landing-page/logo.svg') }}"
          alt="Koperasi Desa Merah Putih"
          class="h-16 w-auto">
      </a>
    </div>

    <!-- Mobile menu button -->
    <div class="flex lg:hidden">
      <button type="button"
        class="-m-2.5 inline-flex items-center justify-center rounded-md p-2.5 transition-colors"
        :class="scrolled ? 'text-gray-700 dark:text-gray-300' : 'text-gray-800 dark:text-gray-200'"
        @click="mobileMenuOpen = !mobileMenuOpen">
        <span class="sr-only">Buka menu</span>
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
        </svg>
      </button>
    </div>

    <!-- Desktop Navigation -->
    <div class="hidden lg:flex lg:gap-x-12">
      <a href="{{ route('home') }}" class="relative text-base font-semibold leading-6 transition-colors {{ request()->routeIs('home') ? 'text-red-600 dark:text-red-400' : '' }}"
        :class="scrolled ? 'text-red-600 dark:text-gray-100 hover:text-red-800 dark:hover:text-red-400' : 'text-red-600 dark:text-gray-100 hover:text-red-700 dark:hover:text-red-300'">
        Beranda
        @if(request()->routeIs('home'))
        <span class="absolute -bottom-1 left-0 w-full h-0.5 bg-red-600 dark:bg-red-400"></span>
        @endif
      </a>
      <a href="{{ route('home') }}#layanan" class="text-base font-semibold leading-6 transition-colors"
        :class="scrolled ? 'text-red-600 dark:text-gray-100 hover:text-red-800 dark:hover:text-red-400' : 'text-red-600 dark:text-gray-100 hover:text-red-700 dark:hover:text-red-300'">
        Layanan
      </a>
      <a href="{{ route('home') }}#testimonials" class="text-base font-semibold leading-6 transition-colors"
        :class="scrolled ? 'text-red-600 dark:text-gray-100 hover:text-red-800 dark:hover:text-red-400' : 'text-red-600 dark:text-gray-100 hover:text-red-700 dark:hover:text-red-300'">
        Testimoni
      </a>
      <a href="{{ route('news.index') }}" class="relative text-base font-semibold leading-6 transition-colors {{ request()->routeIs('news.*') ? 'text-red-600 dark:text-red-400' : '' }}"
        :class="scrolled ? 'text-red-600 dark:text-gray-100 hover:text-red-800 dark:hover:text-red-400' : 'text-red-600 dark:text-gray-100 hover:text-red-700 dark:hover:text-red-300'">
        Berita
        @if(request()->routeIs('news.*'))
        <span class="absolute -bottom-1 left-0 w-full h-0.5 bg-red-600 dark:bg-red-400"></span>
        @endif
      </a>
    </div>

    <!-- Desktop Actions -->
    <div class="hidden lg:flex lg:flex-1 lg:items-center lg:justify-end lg:gap-x-4">
      <!-- Dark Mode Toggle -->
      <button type="button"
        @click="darkMode = !darkMode"
        class="rounded-md p-2 transition-colors"
        :class="scrolled ? 'text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' : 'text-gray-800 dark:text-gray-200 hover:bg-white/10 dark:hover:bg-gray-800/50'"
        aria-label="Toggle dark mode">
        <svg x-show="!darkMode" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
        </svg>
        <svg x-show="darkMode" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" x-cloak>
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
        </svg>
      </button>

      @auth
      <a href="{{ route('dashboard') }}"
        class="text-base font-semibold leading-6 transition-colors"
        :class="scrolled ? 'text-red-600 dark:text-gray-100 hover:text-red-600 dark:hover:text-red-400' : 'text-red-600 dark:text-gray-100 hover:text-red-700 dark:hover:text-red-300'">
        Dashboard <span aria-hidden="true">&rarr;</span>
      </a>
      @else
      <a href="{{ route('login') }}"
        class="text-base font-semibold leading-6 transition-colors"
        :class="scrolled ? 'text-red-600 dark:text-gray-100 hover:text-red-600 dark:hover:text-red-400' : 'text-red-600 dark:text-gray-100 hover:text-red-700 dark:hover:text-red-300'">
        Masuk <span aria-hidden="true">&rarr;</span>
      </a>
      @if(Route::has('register'))
      <a href="{{ route('register') }}"
        class="rounded-md bg-red-600 px-4 py-2 text-base font-semibold text-white shadow-sm hover:bg-red-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600 transition-colors">
        Daftar
      </a>
      @endif
      @endauth
    </div>
  </nav>
</header>