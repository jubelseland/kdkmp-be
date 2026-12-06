@props([
    'title',
    'description' => null,
    'image',
    'crumb' => null,
    'parent' => null,
    'parentUrl' => null,
])

<section
  data-nav-hero
  class="relative isolate overflow-hidden bg-[#072845]"
  style="padding-top: calc(var(--banner-height, 0px) + var(--navbar-height, 88px));">
  <img
    src="{{ asset($image) }}"
    alt=""
    width="1920"
    height="1080"
    class="absolute inset-0 -z-20 h-full w-full object-cover"
    fetchpriority="high"
    decoding="async">
  <div class="korpri-hero-wash absolute inset-0 -z-10"></div>
  <div class="absolute inset-x-0 bottom-0 -z-10 h-2/3 bg-gradient-to-t from-[#072845] to-transparent" aria-hidden="true"></div>

  <div class="mx-auto max-w-7xl px-6 pb-14 pt-12 sm:pb-20 sm:pt-16 lg:px-8 lg:pb-24 lg:pt-20">
    <nav aria-label="Jejak halaman" data-reveal>
      <ol class="flex items-center gap-2 text-sm font-medium text-white/80">
        <li><a href="{{ route('home') }}" class="underline-offset-4 hover:text-white hover:underline">Beranda</a></li>
        @if($parent)
        <li aria-hidden="true">/</li>
        <li><a href="{{ $parentUrl }}" class="underline-offset-4 hover:text-white hover:underline">{{ $parent }}</a></li>
        @endif
        <li aria-hidden="true">/</li>
        <li class="text-[#e8d48b]" aria-current="page">{{ $crumb ?? $title }}</li>
      </ol>
    </nav>

    <h1 data-reveal data-reveal-delay="80" class="mt-6 max-w-3xl text-balance text-4xl font-bold tracking-tight text-white sm:text-5xl lg:text-6xl lg:leading-[1.1]">
      {{ $title }}
    </h1>

    @if($description)
    <p data-reveal data-reveal-delay="160" class="mt-6 max-w-2xl text-lg leading-8 text-slate-100 sm:text-xl sm:leading-9">
      {{ $description }}
    </p>
    @endif

    @if(isset($actions) && $actions->isNotEmpty())
    <div data-reveal data-reveal-delay="240" class="mt-9 flex flex-col gap-3 sm:flex-row sm:items-center">
      {{ $actions }}
    </div>
    @endif
  </div>
</section>
