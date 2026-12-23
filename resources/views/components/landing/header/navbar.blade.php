@php
$isHomePage = request()->routeIs('home', 'layanan', 'tentang', 'tentang.*', 'news.index');
$aboutPages = \App\Support\LandingAbout::pages();

// Item menu memakai satu bentuk. Warna dasar mengikuti halaman (hero gelap atau halaman terang),
// lalu berganti ke navy saat header sudah berupa pill putih (state `scrolled`).
$item = 'relative rounded-md px-3 py-2 text-base font-semibold leading-6 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c9a227]';
$onDark = 'text-white hover:bg-white/10';
$onLight = 'text-[#0b3a6e] hover:bg-slate-100';
$base = $isHomePage ? $onDark : $onLight;
$whenScrolled = "scrolled ? '!text-[#0b3a6e] hover:!bg-slate-100' : ''";
$active = fn (string ...$routes) => request()->routeIs(...$routes);
@endphp

<header class="pointer-events-none fixed inset-x-0 z-50 px-3 transition-[top] duration-300 sm:px-4"
  :style="`top: ${pill ? 0 : bannerHeight}px`">
  <nav aria-label="Navigasi utama"
    class="pointer-events-auto mx-auto flex w-full items-center justify-between transition-[max-width,margin,padding,border-radius,background-color,box-shadow] duration-500 ease-[cubic-bezier(0.22,0.7,0.2,1)]"
    :class="!pill
      ? 'max-w-[96rem] rounded-none bg-transparent px-1 py-5 sm:px-3 lg:px-6'
      : (scrolled
        ? 'mt-3 max-w-6xl rounded-[2rem] bg-white/95 px-4 py-2 shadow-lg ring-1 ring-slate-900/10 backdrop-blur-md sm:px-5 lg:px-6'
        : 'mt-3 max-w-6xl rounded-[2rem] bg-[#072845]/90 px-4 py-2 shadow-lg ring-1 ring-white/15 backdrop-blur-md sm:px-5 lg:px-6')">

    <div class="flex lg:flex-1">
      <a href="{{ route('home') }}" aria-label="DIGIKOP KORPRI Banten, ke beranda" class="-m-1.5 flex items-center gap-2.5 p-1.5">
        {{-- Mode terang di atas hero gelap; mode gelap saat pill putih (scrolled) atau halaman non-home --}}
        <img src="{{ asset('assets/logos/logo-digikop-mark-putih.svg') }}" alt="DIGIKOP KORPRI Banten"
          width="671" height="574" class="h-9 w-auto sm:h-10 {{ $isHomePage ? '' : 'hidden' }}"
          :class="scrolled ? '!hidden' : ''">
        <img src="{{ asset('assets/logos/logo-digikop-mark.svg') }}" alt="" aria-hidden="true"
          width="671" height="574" class="hidden h-9 w-auto sm:h-10 {{ $isHomePage ? '' : '!block' }}"
          :class="scrolled ? '!block' : ''">
        <span
          class="ml-1 hidden text-left text-sm font-bold leading-tight sm:block {{ $isHomePage ? 'text-white' : 'text-[#0b3a6e]' }}"
          :class="scrolled ? '!text-[#0b3a6e]' : ''">
          DIGIKOP<br class="hidden xl:inline"> KORPRI Banten
        </span>
      </a>
    </div>

    <div class="flex lg:hidden">
      <button type="button"
        class="-m-2.5 inline-flex items-center justify-center rounded-full p-3 transition-colors {{ $isHomePage ? 'text-white hover:bg-white/10' : 'text-slate-700 hover:bg-slate-100' }}"
        :class="scrolled ? '!text-slate-700 hover:!bg-slate-100' : ''"
        :aria-expanded="mobileMenuOpen"
        @click="mobileMenuOpen = !mobileMenuOpen">
        <span class="sr-only">Buka menu</span>
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
        </svg>
      </button>
    </div>

    <ul role="list" class="hidden lg:flex lg:items-center lg:gap-x-1 xl:gap-x-3">
      <li>
        <a href="{{ route('home') }}"
          @if($active('home')) aria-current="page" @endif
          class="{{ $item }} {{ $active('home') ? 'text-[#c9a227] hover:bg-white/10' : $base }}"
          :class="{{ $whenScrolled }}">
          Beranda
          @if($active('home'))<span class="absolute inset-x-3 -bottom-0.5 h-0.5 rounded-full bg-[#c9a227]"></span>@endif
        </a>
      </li>

      <li>
        <a href="{{ route('layanan') }}"
          @if($active('layanan')) aria-current="page" @endif
          class="{{ $item }} {{ $active('layanan') ? 'text-[#c9a227] hover:bg-white/10' : $base }}"
          :class="{{ $whenScrolled }}">
          Layanan
          @if($active('layanan'))<span class="absolute inset-x-3 -bottom-0.5 h-0.5 rounded-full bg-[#c9a227]"></span>@endif
        </a>
      </li>

      {{-- Tentang Kami bercabang, tiap cabang punya halaman sendiri. Pola mengikuti shadcn NavigationMenu: hover atau klik membuka, Esc menutup, panah menggeser fokus. --}}
      <li class="relative"
        x-data="navMenu"
        @mouseenter="enter()"
        @mouseleave="leave()"
        @keydown.escape="close(true)"
        @focusout="onFocusOut($event)"
        @click.outside="close()">
        <button type="button" x-ref="trigger"
          aria-controls="menu-tentang"
          aria-haspopup="true"
          :aria-expanded="open"
          @click="toggle()"
          @keydown.arrow-down.prevent="openAndFocus()"
          class="{{ $item }} group inline-flex items-center gap-1 {{ $active('tentang', 'tentang.*') ? 'text-[#c9a227] hover:bg-white/10' : $base }}"
          :class="[{{ $whenScrolled }}, open && (scrolled ? '!bg-slate-100' : 'bg-white/10')]">
          Tentang Kami
          <svg class="relative top-px size-3.5 transition-transform duration-300" :class="open && 'rotate-180'" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
          @if($active('tentang', 'tentang.*'))<span class="absolute inset-x-3 -bottom-0.5 h-0.5 rounded-full bg-[#c9a227]"></span>@endif
        </button>

        <div id="menu-tentang" x-ref="panel" x-show="open" x-cloak
          x-transition:enter="transition duration-200 ease-out"
          x-transition:enter-start="opacity-0 scale-95"
          x-transition:enter-end="opacity-100 scale-100"
          x-transition:leave="transition duration-150 ease-in"
          x-transition:leave-start="opacity-100 scale-100"
          x-transition:leave-end="opacity-0 scale-95"
          @keydown.arrow-down.prevent="moveFocus(1)"
          @keydown.arrow-up.prevent="moveFocus(-1)"
          @keydown.home.prevent="focusItem(0)"
          @keydown.end.prevent="focusItem(-1)"
          class="absolute left-1/2 top-full z-50 w-[20rem] origin-top -translate-x-1/2 pt-3">
          <div class="rounded-xl border border-slate-200 bg-white p-2 text-slate-900 shadow-xl">
            <ul role="list">
              @foreach($aboutPages as $page)
              <li>
                <a href="{{ route($page['route']) }}" data-nav-link @click="close()"
                  @if(request()->routeIs($page['route'])) aria-current="page" @endif
                  class="flex flex-col gap-1 rounded-lg p-3 outline-none transition-colors hover:bg-slate-100 focus-visible:bg-slate-100 focus-visible:ring-2 focus-visible:ring-[#0b3a6e]/40 {{ request()->routeIs($page['route']) ? 'bg-slate-50' : '' }}">
                  <span class="text-base font-semibold leading-none text-[#0b3a6e]">{{ $page['title'] }}</span>
                  <span class="text-sm leading-snug text-slate-600">{{ $page['summary'] }}</span>
                </a>
              </li>
              @endforeach
            </ul>
          </div>
        </div>
      </li>
      <li>
        <a href="{{ route('kontak') }}"
          @if($active('kontak')) aria-current="page" @endif
          class="{{ $item }} {{ $active('kontak') ? 'text-[#c9a227] hover:bg-white/10' : $base }}"
          :class="{{ $whenScrolled }}">
          Kontak
          @if($active('kontak'))<span class="absolute inset-x-3 -bottom-0.5 h-0.5 rounded-full bg-[#c9a227]"></span>@endif
        </a>
      </li>
    </ul>

    <div class="hidden lg:flex lg:flex-1 lg:items-center lg:justify-end lg:gap-x-2">
      @auth
      <a href="{{ route('dashboard') }}" class="{{ $item }} {{ $base }}" :class="{{ $whenScrolled }}">Dashboard</a>
      @else
      <a href="{{ route('login') }}" class="{{ $item }} {{ $base }}" :class="{{ $whenScrolled }}">Masuk</a>
      @endauth
    </div>
  </nav>
</header>
