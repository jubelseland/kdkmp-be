<div class="lg:hidden fixed inset-0 z-[100]"
  role="dialog"
  aria-modal="true"
  x-show="mobileMenuOpen"
  x-cloak
  @click.away="mobileMenuOpen = false"
  style="display: none;">

  <!-- Background backdrop -->
  <div class="fixed inset-0 bg-gray-900/50 dark:bg-gray-900/70"
    @click="mobileMenuOpen = false">
  </div>

  <!-- Slide-over panel -->
  <div class="fixed inset-y-0 right-0 w-full max-w-sm overflow-y-auto bg-white dark:bg-gray-900 px-6 py-6 shadow-xl"
    x-transition:enter="transition ease-out duration-300"
    x-transition:enter-start="opacity-0 translate-x-full"
    x-transition:enter-end="opacity-100 translate-x-0"
    x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="opacity-100 translate-x-0"
    x-transition:leave-end="opacity-0 translate-x-full">

    <!-- Header -->
    <div class="flex items-center justify-between">
      <a href="{{ route('home') }}" class="-m-1.5 p-1.5 flex items-center gap-2">
        <img src="{{ asset('assets/landing-page/logo.svg') }}"
          alt="Koperasi Desa Merah Putih"
          class="h-16 w-auto">
      </a>
      <button type="button"
        class="-m-2.5 rounded-md p-2.5 text-gray-700 dark:text-gray-300"
        @click="mobileMenuOpen = false">
        <span class="sr-only">Tutup menu</span>
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
        </svg>
      </button>
    </div>

    <!-- Menu Content -->
    <div class="mt-6 flow-root">
      <div class="-my-6 divide-y divide-gray-500/10">
        <!-- Navigation Links -->
        <div class="space-y-2 py-6">
          <button type="button"
            @click="darkMode = !darkMode; mobileMenuOpen = false"
            class="-mx-3 w-full text-left block rounded-lg px-3 py-2 text-base font-semibold leading-7 text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-800">
            <span x-show="!darkMode">🌙 Mode Gelap</span>
            <span x-show="darkMode" x-cloak>☀️ Mode Terang</span>
          </button>
          <a href="{{ route('home') }}"
            class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 {{ request()->routeIs('home') ? 'bg-red-50 dark:bg-red-900/20 text-red-600 dark:text-red-400 border-l-4 border-red-600' : 'text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-800' }}"
            @click="mobileMenuOpen = false">
            Beranda
          </a>
          <a href="{{ route('home') }}#layanan"
            class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-800"
            @click="mobileMenuOpen = false">
            Layanan
          </a>
          <a href="{{ route('home') }}#testimonials"
            class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-800"
            @click="mobileMenuOpen = false">
            Testimoni
          </a>
          <a href="{{ route('news.index') }}"
            class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 {{ request()->routeIs('news.*') ? 'bg-red-50 dark:bg-red-900/20 text-red-600 dark:text-red-400 border-l-4 border-red-600' : 'text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-800' }}"
            @click="mobileMenuOpen = false">
            Berita
          </a>
        </div>

        <!-- Auth Links -->
        <div class="py-6">
          @auth
          <a href="{{ route('dashboard') }}"
            class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-800"
            @click="mobileMenuOpen = false">
            Dashboard
          </a>
          @else
          <a href="{{ route('login') }}"
            class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-800"
            @click="mobileMenuOpen = false">
            Masuk
          </a>
          @if(Route::has('register'))
          <a href="{{ route('register') }}"
            class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-800"
            @click="mobileMenuOpen = false">
            Daftar
          </a>
          @endif
          @endauth
        </div>
      </div>
    </div>
  </div>
</div>