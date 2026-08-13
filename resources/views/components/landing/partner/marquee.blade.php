@props(['logos' => []])

<div class="bg-white py-12 sm:py-16">
  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <div class="overflow-hidden">
      <div class="flex gap-x-8 sm:gap-x-10 lg:gap-x-12"
        style="animation: marquee 30s linear infinite;"
        @mouseenter="$el.style.animationPlayState = 'paused'"
        @mouseleave="$el.style.animationPlayState = 'running'">

        @php
        $defaultLogos = [
        ['url' => asset('assets/logos/logo-simkopdes.webp'), 'alt' => 'SIMKOPDES'],
        ['url' => asset('assets/logos/logo-bsi.svg'), 'alt' => 'Bank Syariah Indonesia'],
        ['url' => asset('assets/logos/logo-btn.webp'), 'alt' => 'Bank BTN'],
        ['url' => asset('assets/logos/logo-tangerang-gemilang.png'), 'alt' => 'Kabupaten Tangerang Gemilang'],
        ['url' => asset('assets/logos/logo-partner-1.svg'), 'alt' => 'Dinas Koperasi dan UMKM Kabupaten Tangerang'],
        ['url' => asset('assets/logos/logo-partner-2.svg'), 'alt' => 'Kabupaten Tangerang'],
        ['url' => asset('assets/logos/logo-orumah-solusi-pintar.png'), 'alt' => 'Orumah Solusi Pintar'],
        ['url' => asset('assets/logos/logo-kdkmp.png'), 'alt' => 'Koperasi Desa Kelurahan Merah Putih'],
        ];

        $logoList = !empty($logos) ? $logos : $defaultLogos;
        @endphp

        <!-- First set of logos -->
        @foreach($logoList as $logo)
        <img width="158"
          height="48"
          src="{{ $logo['url'] }}"
          alt="{{ $logo['alt'] }}"
          loading="lazy"
          class="h-12 w-auto flex-shrink-0 object-contain transition-all duration-300 ease-in-out hover:scale-110 hover:brightness-125 hover:opacity-90 cursor-pointer" />
        @endforeach

        <!-- Duplicate set for seamless loop -->
        @foreach($logoList as $logo)
        <img width="158"
          height="48"
          src="{{ $logo['url'] }}"
          alt="{{ $logo['alt'] }}"
          loading="lazy"
          aria-hidden="true"
          class="h-12 w-auto flex-shrink-0 object-contain transition-all duration-300 ease-in-out hover:scale-110 hover:brightness-125 hover:opacity-90 cursor-pointer" />
        @endforeach
      </div>
    </div>
  </div>
</div>