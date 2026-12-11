@once
@push('styles')
<style>
  .hub-scribble { stroke-dasharray: 1; stroke-dashoffset: 1; transition: stroke-dashoffset 1.1s cubic-bezier(.65,0,.35,1) .2s; }
  .hub-scribble-2 { transition-duration: .8s; transition-delay: 1s; }
  .hub-scribble.is-on { stroke-dashoffset: 0; }
  @media (prefers-reduced-motion: reduce) { .hub-scribble { transition: none; stroke-dashoffset: 0; } }
</style>
@endpush
@endonce
@php $g = \App\Support\HubLanding::greeting(); @endphp
<section id="tentang-kami" class="scroll-mt-24 bg-white px-4 py-16 sm:py-20" aria-labelledby="sambutan-h">
  <div class="mx-auto max-w-6xl">
    <div class="flex flex-wrap items-center gap-4">
      <h2 id="sambutan-h" class="rounded-r-3xl rounded-bl-3xl bg-[#2872c8] px-6 py-2 text-xl font-extrabold text-white">Tentang Kami</h2>
      <p x-data="{ on: false }" x-init="'IntersectionObserver' in window ? new IntersectionObserver(([e]) => { if (e.isIntersecting) { on = true } }, { threshold: .8 }).observe($el) : on = true"
        class="relative inline-block pb-4 text-lg font-semibold italic text-[#1d54a0] sm:text-xl">
        &ldquo;{{ $g['quote'] }}&rdquo;
        {{-- Coretan spidol dua lapis, tergambar dari kiri ke kanan --}}
        <svg class="pointer-events-none absolute inset-x-0 bottom-0 h-4 w-full text-[#f5b800]" viewBox="0 0 400 20" preserveAspectRatio="none" fill="none" aria-hidden="true">
          <path pathLength="1" d="M3 12C34 5 58 15 96 9S158 4 190 11 252 16 290 8 356 4 397 10" stroke="currentColor" stroke-width="4.5" stroke-linecap="round" stroke-linejoin="round" class="hub-scribble" :class="on && 'is-on'"/>
          <path pathLength="1" d="M12 17C52 11 88 18 132 13S210 9 246 15 330 12 384 15" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" opacity=".75" class="hub-scribble hub-scribble-2" :class="on && 'is-on'"/>
        </svg>
      </p>
    </div>
    <div class="mt-8 grid gap-8 md:grid-cols-[17rem_1fr]">
      <figure class="mx-auto w-full max-w-[15rem] self-start rounded-3xl md:mx-0 md:max-w-none bg-[#f3f8fe] p-4 ring-1 ring-sky-100">
        @if($g['photo'])
          <img src="{{ $g['photo'] }}" alt="{{ $g['name'] ?? $g['role'] }}" loading="lazy" class="aspect-[3/4] w-full rounded-2xl object-cover object-[62%_center]">
        @else
          <div class="flex aspect-[3/4] w-full items-center justify-center rounded-2xl bg-gradient-to-b from-[#dcebfb] to-white"><img src="{{ asset('assets/logos/hub-lockup.webp') }}" alt="Koperasi Hub" class="w-4/5"></div>
        @endif
        <figcaption class="mt-3 text-center text-base font-semibold text-slate-700">{{ $g['name'] ?? $g['role'] }}@if($g['name'])<span class="block text-sm font-medium text-slate-500">{{ $g['role'] }}</span>@endif</figcaption>
      </figure>
      <div class="space-y-5 text-lg leading-8 text-slate-600">
        @foreach($g['paragraphs'] as $p)<p>{{ $p }}</p>@endforeach
      </div>
    </div>
  </div>
</section>
