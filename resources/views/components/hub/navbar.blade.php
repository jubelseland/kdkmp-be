@props(['portal' => null])
@php
  $home = route('home');
  $links = $portal
    ? [['Beranda', '#beranda'], ['Unit Usaha', '#unit-usaha'], ['Organisasi', null, [['Data Keanggotaan', '#anggota'], ['Struktur Pengurus', '#pengurus']]], ['Media', null, [['Galeri Kegiatan', '#galeri'], ['Kabar Koperasi', '#berita']]]]
    : [['Beranda', $home], ['Tentang', route('tentang')], ['Koperasi', route('koperasi.index')], ['Statistik', $home.'#statistik'], ['Berita', route('news.index')]];
  $app = config('app.mobile_apps.member');
  $flat = collect($links)->flatMap(fn ($l) => isset($l[2]) ? $l[2] : [$l])->all();
@endphp
<header class="fixed inset-x-0 top-0 z-50 px-3 pt-3 sm:px-4">
  <nav aria-label="Navigasi utama"
    class="mx-auto flex max-w-6xl items-center justify-between rounded-full bg-white/95 px-4 py-1.5 ring-1 ring-sky-900/10 backdrop-blur-md transition-shadow"
    :class="scrolled && 'shadow-lg shadow-sky-900/10'">
    <a href="{{ $home }}" class="flex items-center gap-0.5" aria-label="Koperasi Hub, ke beranda">
      @if($portal)
      <img src="{{ asset('assets/logos/hub-mark.webp') }}" alt="" width="44" height="44" class="h-11 w-11">
      <span class="text-base font-bold leading-tight text-[#2872c8]">
        {{ \Illuminate\Support\Str::limit($portal->name, 52) }}
        <span class="block text-xs font-medium text-slate-500">di Koperasi Hub</span>
      </span>
      @else
      <img src="{{ asset('assets/logos/hub-lockup.webp') }}" alt="Koperasi Hub" width="720" height="421" class="h-14 w-auto">
      @endif
    </a>

    <ul class="hidden items-center gap-1 lg:flex">
      @foreach($links as $l)
        @php [$label, $href] = $l; $subs = $l[2] ?? null; @endphp
        @if($subs)
          <li class="relative" x-data="{ open: false }" @mouseenter="open = true" @mouseleave="open = false" @keydown.escape="open = false" @click.outside="open = false">
            <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true" class="inline-flex items-center gap-1 rounded-full px-3.5 py-2 text-[15px] font-semibold text-slate-700 transition-colors hover:bg-sky-100 hover:text-[#2872c8]" :class="open && 'bg-sky-100 text-[#2872c8]'">
              {{ $label }}
              <svg class="size-4 transition-transform" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
            </button>
            <div x-show="open" x-cloak x-transition.opacity.duration.150ms style="display:none" class="absolute left-1/2 top-full z-10 w-56 -translate-x-1/2 pt-2">
              <div class="rounded-2xl bg-white p-1.5 shadow-lg shadow-sky-900/10 ring-1 ring-sky-900/10">
                @foreach($subs as [$sl, $sh])
                  <a href="{{ $sh }}" @click="open = false" class="block rounded-xl px-3.5 py-2.5 text-[15px] font-semibold text-slate-700 hover:bg-sky-50 hover:text-[#2872c8]">{{ $sl }}</a>
                @endforeach
              </div>
            </div>
          </li>
        @else
          <li><a href="{{ $href }}" @if(url()->current() === $href) aria-current="page" @endif class="rounded-full px-3.5 py-2 text-[15px] font-semibold transition-colors hover:bg-sky-100 hover:text-[#2872c8] {{ url()->current() === $href ? 'bg-sky-100 text-[#2872c8]' : 'text-slate-700' }}">{{ $label }}</a></li>
        @endif
      @endforeach
    </ul>

    <div class="hidden items-center gap-2 lg:flex">
      @auth
        <a href="{{ route('dashboard') }}" class="rounded-full {{ $portal ? 'bg-[#2872c8] px-5 text-white hover:bg-[#1f62b4]' : 'px-4 text-[#2872c8] hover:bg-sky-100' }} py-2 text-[15px] font-semibold transition-colors">Dashboard</a>
      @else
        <a href="{{ route('login') }}" class="rounded-full {{ $portal ? 'bg-[#2872c8] px-5 text-white hover:bg-[#1f62b4]' : 'px-4 text-[#2872c8] hover:bg-sky-100' }} py-2 text-[15px] font-semibold transition-colors">Masuk</a>
      @endauth
      @unless($portal)<a href="{{ $app }}" target="_blank" rel="noopener" class="rounded-full bg-[#2872c8] px-5 py-2 text-[15px] font-semibold text-white transition-colors hover:bg-[#1f62b4]">Download Aplikasi</a>@endunless
    </div>

    <button type="button" class="rounded-full p-2.5 text-[#2872c8] hover:bg-sky-100 lg:hidden" :aria-expanded="menu" @click="menu = !menu">
      <span class="sr-only">Buka menu</span>
      <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/></svg>
    </button>
  </nav>

  <div x-show="menu" x-cloak x-transition @click.outside="menu = false"
    class="mx-auto mt-2 max-w-6xl rounded-3xl bg-white p-3 shadow-xl ring-1 ring-sky-900/10 lg:hidden">
    @foreach($flat as [$label, $href])
      <a href="{{ $href }}" @click="menu = false" class="block rounded-2xl px-4 py-3 text-base font-semibold text-slate-700 hover:bg-sky-50">{{ $label }}</a>
    @endforeach
    <div class="mt-2 grid gap-2 border-t border-slate-100 pt-3">
      <a href="{{ route('login') }}" class="rounded-full border border-[#2872c8]/30 px-4 py-3 text-center font-semibold text-[#2872c8]">Masuk</a>
      @unless($portal)<a href="{{ $app }}" target="_blank" rel="noopener" class="rounded-full bg-[#2872c8] px-4 py-3 text-center font-semibold text-white">Download Aplikasi</a>@endunless
    </div>
  </div>
</header>
