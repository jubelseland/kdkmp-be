@props(['stats' => []])

@php
    $stats = is_array($stats) && count($stats) ? $stats : \App\Support\LandingStats::forHero();

    // Foto kegiatan. Tambah foto baru cukup dengan menambah baris di sini (sumber saat ini 800px; makin lebar makin tajam, disarankan 1600px ke atas).
    $slides = [
        ['src' => 'assets/images/pengukuhan-penyerahan-panji.webp', 'label' => 'Penyerahan panji pada pengukuhan pengurus KORPRI'],
        ['src' => 'assets/images/pengukuhan-sambutan.webp', 'label' => 'Sambutan pada pengukuhan pengurus KORPRI'],
        ['src' => 'assets/images/pengukuhan-barisan-pengurus.webp', 'label' => 'Pengurus KORPRI usai pengukuhan'],
    ];
@endphp

<section
  class="relative isolate flex min-h-[100svh] flex-col overflow-hidden bg-[#072845]"
  id="beranda"
  data-nav-hero
  x-data="heroSlides({{ count($slides) }})"
  style="padding-top: calc(var(--banner-height, 0px) + var(--navbar-height, 88px));">
  <div class="absolute inset-0 -z-20" aria-hidden="true">
    @foreach($slides as $slide)
    <img
      src="{{ asset($slide['src']) }}"
      alt=""
      width="1920"
      height="1080"
      class="absolute inset-0 h-full w-full object-cover transition-opacity duration-1000 ease-in-out motion-reduce:transition-none {{ $loop->first ? '' : 'opacity-0' }}"
      :class="current === {{ $loop->index }} ? 'opacity-100' : 'opacity-0'"
      @if($loop->first) fetchpriority="high" decoding="async" @else loading="lazy" decoding="async" @endif />
    @endforeach
  </div>

  <div class="korpri-hero-wash absolute inset-0 -z-10"></div>
  {{-- Black backshadow — pola Simkopdes, bukan kotak stats --}}
  <div
    class="pointer-events-none absolute inset-x-0 bottom-0 z-0 h-[70%] bg-gradient-to-t from-black via-black/70 to-transparent"
    aria-hidden="true"></div>

  <div class="relative z-10 mx-auto flex w-full max-w-7xl flex-1 flex-col justify-end px-6 pb-14 pt-10 lg:px-8">
    <div class="grid items-end gap-10 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] lg:gap-12">
      <div class="max-w-2xl">
        <p class="text-sm font-medium tracking-wide text-white/90" data-reveal>
          KPRI KORPRI Banten
        </p>

        <h1 data-reveal data-reveal-delay="80" class="mt-3 text-3xl font-bold tracking-tight text-white sm:text-4xl lg:text-[2.75rem] lg:leading-[1.15]">
          Mewujudkan Kesejahteraan ASN Provinsi Banten Melalui Layanan Koperasi Modern
        </h1>

        <p data-reveal data-reveal-delay="160" class="mt-5 max-w-xl text-base leading-7 text-white/90 sm:text-lg sm:leading-8">
          Simpan pinjam, pengadaan barang dan jasa, kepemilikan kendaraan, dan cleaning service untuk pegawai di lingkungan Pemprov Banten. Daftar jadi anggota langsung dari situs ini.
        </p>

        <div data-reveal data-reveal-delay="240" class="mt-8 flex flex-col gap-3 sm:flex-row sm:items-center">
          <a
            href="{{ route('register') }}"
            class="inline-flex h-12 items-center justify-center gap-2 rounded-full bg-[#c9a227] px-6 text-base font-semibold text-[#072845] shadow-sm transition hover:bg-[#e8d48b] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c9a227]">
            Daftar Keanggotaan Koperasi
            <span aria-hidden="true">›</span>
          </a>
          <a
            href="#layanan"
            class="inline-flex h-12 items-center justify-center rounded-full border border-white/50 px-6 text-base font-semibold text-white transition hover:border-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
            Lihat Layanan
          </a>
        </div>
      </div>

      <dl data-reveal data-reveal-delay="320" class="grid grid-cols-2 gap-x-6 gap-y-8 sm:grid-cols-4 sm:gap-x-0">
        @foreach($stats as $stat)
          <div class="sm:border-l sm:border-white/25 sm:px-5 {{ $loop->first ? 'sm:border-l-0 sm:pl-0' : '' }}">
            <dd class="text-2xl font-bold tabular-nums tracking-tight text-white drop-shadow-[0_2px_10px_rgba(0,0,0,0.85)] sm:text-3xl lg:text-[2rem]">
              <span class="sr-only">{{ $stat['formatted'] }}</span>
              <span aria-hidden="true" data-countup="{{ $stat['value'] }}">{{ $stat['formatted'] }}</span>
            </dd>
            <dt class="mt-1.5 text-xs leading-snug text-white/85 sm:text-sm">
              {{ $stat['label'] }}
            </dt>
          </div>
        @endforeach
      </dl>
    </div>
  </div>
</section>
