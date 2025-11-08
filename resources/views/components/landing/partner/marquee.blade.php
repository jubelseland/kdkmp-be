@props(['logos' => []])

<div class="bg-white dark:bg-gray-900 py-12 sm:py-16">
  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <div class="overflow-hidden">
      <div class="flex gap-x-8 sm:gap-x-10 lg:gap-x-12"
        style="animation: marquee 30s linear infinite;"
        @mouseenter="$el.style.animationPlayState = 'paused'"
        @mouseleave="$el.style.animationPlayState = 'running'">

        @php
        $defaultLogos = [
        ['url' => asset('assets/landing-page/bsi.svg'), 'alt' => 'Bank Syariah Indonesia'],
        ['url' => asset('assets/landing-page/partner-1.svg'), 'darkUrl' => asset('assets/landing-page/partner-1-light.svg'), 'alt' => 'Partner 1'],
        ['url' => asset('assets/landing-page/orumah-management.png'), 'alt' => 'Orumah Management'],
        ['url' => asset('assets/landing-page/partner-2.svg'), 'darkUrl' => asset('assets/landing-page/partner-2-light.svg'), 'alt' => 'Partner 2'],
        ['url' => asset('assets/landing-page/orumah-solusi-pintar.png'), 'alt' => 'Orumah Solusi Pintar'],
        ['url' => asset('assets/landing-page/partner-3.svg'), 'alt' => 'Partner 3'],
        ];

        $logoList = !empty($logos) ? $logos : $defaultLogos;
        @endphp

        <!-- First set of logos -->
        @foreach($logoList as $logo)
        @if(isset($logo['darkUrl']))
        <!-- Light mode logo -->
        <img width="158"
          height="48"
          src="{{ $logo['url'] }}"
          alt="{{ $logo['alt'] }}"
          loading="lazy"
          x-show="!darkMode"
          class="h-12 w-auto flex-shrink-0 object-contain transition-all duration-300 ease-in-out hover:scale-110 hover:brightness-125 hover:opacity-90 cursor-pointer" />
        <!-- Dark mode logo -->
        <img width="158"
          height="48"
          src="{{ $logo['darkUrl'] }}"
          alt="{{ $logo['alt'] }}"
          loading="lazy"
          x-show="darkMode"
          x-cloak
          class="h-12 w-auto flex-shrink-0 object-contain transition-all duration-300 ease-in-out hover:scale-110 hover:brightness-125 hover:opacity-90 cursor-pointer" />
        @else
        <img width="158"
          height="48"
          src="{{ $logo['url'] }}"
          alt="{{ $logo['alt'] }}"
          loading="lazy"
          class="h-12 w-auto flex-shrink-0 object-contain transition-all duration-300 ease-in-out hover:scale-110 hover:brightness-125 hover:opacity-90 cursor-pointer" />
        @endif
        @endforeach

        <!-- Duplicate set for seamless loop -->
        @foreach($logoList as $logo)
        @if(isset($logo['darkUrl']))
        <!-- Light mode logo -->
        <img width="158"
          height="48"
          src="{{ $logo['url'] }}"
          alt="{{ $logo['alt'] }}"
          loading="lazy"
          aria-hidden="true"
          x-show="!darkMode"
          class="h-12 w-auto flex-shrink-0 object-contain transition-all duration-300 ease-in-out hover:scale-110 hover:brightness-125 hover:opacity-90 cursor-pointer" />
        <!-- Dark mode logo -->
        <img width="158"
          height="48"
          src="{{ $logo['darkUrl'] }}"
          alt="{{ $logo['alt'] }}"
          loading="lazy"
          aria-hidden="true"
          x-show="darkMode"
          x-cloak
          class="h-12 w-auto flex-shrink-0 object-contain transition-all duration-300 ease-in-out hover:scale-110 hover:brightness-125 hover:opacity-90 cursor-pointer" />
        @else
        <img width="158"
          height="48"
          src="{{ $logo['url'] }}"
          alt="{{ $logo['alt'] }}"
          loading="lazy"
          aria-hidden="true"
          class="h-12 w-auto flex-shrink-0 object-contain transition-all duration-300 ease-in-out hover:scale-110 hover:brightness-125 hover:opacity-90 cursor-pointer" />
        @endif
        @endforeach
      </div>
    </div>
  </div>
</div>