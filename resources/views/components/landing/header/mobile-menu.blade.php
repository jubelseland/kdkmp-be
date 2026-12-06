<div class="lg:hidden fixed inset-0 z-[100]"
  role="dialog"
  aria-modal="true"
  x-show="mobileMenuOpen"
  x-cloak
  @click.away="mobileMenuOpen = false"
  style="display: none;">

  <div class="fixed inset-0 bg-slate-900/50" @click="mobileMenuOpen = false"></div>

  <div class="fixed inset-y-0 right-0 w-full max-w-sm overflow-y-auto bg-white px-6 py-6 shadow-xl"
    x-transition:enter="transition ease-out duration-300"
    x-transition:enter-start="opacity-0 translate-x-full"
    x-transition:enter-end="opacity-100 translate-x-0"
    x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="opacity-100 translate-x-0"
    x-transition:leave-end="opacity-0 translate-x-full">

    <div class="flex items-center justify-between">
      <a href="{{ route('home') }}" class="-m-1.5 flex items-center gap-2 p-1.5">
        <img src="{{ asset('assets/logos/lambang-banten.png') }}" alt="Lambang Provinsi Banten"
          width="126" height="132" class="h-10 w-auto">
        <img src="{{ asset('assets/logos/logo-korpri.png') }}" alt="Logo KORPRI"
          width="130" height="132" class="h-10 w-auto">
        <span class="ml-1 text-sm font-bold leading-tight text-[#0b3a6e]">KPRI KORPRI Banten</span>
      </a>
      <button type="button"
        class="-m-2.5 rounded-md p-2.5 text-slate-700"
        @click="mobileMenuOpen = false">
        <span class="sr-only">Tutup menu</span>
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
        </svg>
      </button>
    </div>

    <div class="mt-6 flow-root">
      <div class="-my-6 divide-y divide-slate-500/10">
        <div class="space-y-2 py-6">
          <a href="{{ route('home') }}"
            class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 {{ request()->routeIs('home') ? 'border-l-4 border-[#c9a227] bg-slate-50 text-[#0b3a6e]' : 'text-slate-900 hover:bg-slate-50' }}"
            @click="mobileMenuOpen = false">
            Beranda
          </a>
          <a href="{{ route('layanan') }}"
            class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 {{ request()->routeIs('layanan') ? 'border-l-4 border-[#c9a227] bg-slate-50 text-[#0b3a6e]' : 'text-slate-900 hover:bg-slate-50' }}"
            @click="mobileMenuOpen = false">
            Layanan
          </a>
          <div x-data="{ sub: {{ request()->routeIs('tentang', 'tentang.*') ? 'true' : 'false' }} }">
            <button type="button"
              class="-mx-3 flex w-[calc(100%+1.5rem)] items-center justify-between rounded-lg px-3 py-2 text-left text-base font-semibold leading-7 {{ request()->routeIs('tentang', 'tentang.*') ? 'border-l-4 border-[#c9a227] bg-slate-50 text-[#0b3a6e]' : 'text-slate-900 hover:bg-slate-50' }}"
              :aria-expanded="sub"
              aria-controls="mobile-tentang"
              @click="sub = !sub">
              Tentang Kami
              <svg class="h-4 w-4 transition-transform duration-200" :class="sub && 'rotate-180'" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 8 5 5 5-5"/></svg>
            </button>
            <ul id="mobile-tentang" x-show="sub" x-collapse x-cloak role="list" class="mt-1 space-y-1 border-l border-slate-200 pl-4">
              @foreach(\App\Support\LandingAbout::pages() as $page)
              <li>
                <a href="{{ route($page['route']) }}"
                  @if(request()->routeIs($page['route'])) aria-current="page" @endif
                  class="-ml-1 block rounded-lg px-3 py-2 text-base leading-7 hover:bg-slate-50 hover:text-[#0b3a6e] {{ request()->routeIs($page['route']) ? 'font-semibold text-[#0b3a6e]' : 'text-slate-700' }}"
                  @click="mobileMenuOpen = false">
                  {{ $page['title'] }}
                </a>
              </li>
              @endforeach
            </ul>
          </div>
          <a href="{{ route('kontak') }}"
            class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 {{ request()->routeIs('kontak') ? 'border-l-4 border-[#c9a227] bg-slate-50 text-[#0b3a6e]' : 'text-slate-900 hover:bg-slate-50' }}"
            @click="mobileMenuOpen = false">
            Kontak
          </a>
          <a href="{{ route('news.index') }}"
            class="-mx-3 block rounded-lg px-3 py-2 text-base font-semibold leading-7 {{ request()->routeIs('news.*') ? 'border-l-4 border-[#c9a227] bg-slate-50 text-[#0b3a6e]' : 'text-slate-900 hover:bg-slate-50' }}"
            @click="mobileMenuOpen = false">
            Artikel & Berita
          </a>
        </div>

        <div class="py-6">
          @auth
          <a href="{{ route('dashboard') }}"
            class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-slate-900 hover:bg-slate-50"
            @click="mobileMenuOpen = false">
            Dashboard
          </a>
          @else
          <a href="{{ route('login') }}"
            class="-mx-3 block rounded-lg px-3 py-2.5 text-base font-semibold leading-7 text-slate-900 hover:bg-slate-50"
            @click="mobileMenuOpen = false">
            Masuk
          </a>
          <a href="{{ route('register') }}"
            class="-mx-3 mt-2 block rounded-md bg-[#c9a227] px-3 py-2.5 text-center text-base font-semibold text-[#072845] hover:bg-[#e8d48b]"
            @click="mobileMenuOpen = false">
            Daftar Anggota
          </a>
          @endauth
        </div>
      </div>
    </div>
  </div>
</div>
