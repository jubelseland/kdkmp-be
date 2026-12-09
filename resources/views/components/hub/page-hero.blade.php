@props(['title', 'lead' => null, 'crumb' => null])
<section class="relative isolate overflow-hidden bg-gradient-to-b from-[#e3effc] to-[#f3f8fe] px-4 pb-14 pt-32 sm:pt-40">
  <div class="mx-auto max-w-6xl">
    <nav aria-label="Jejak halaman" class="text-sm font-semibold text-[#2872c8]"><a href="{{ route('home') }}" class="hover:underline">Beranda</a> <span class="text-slate-400">/</span> <span class="text-slate-600">{{ $crumb ?? $title }}</span></nav>
    <h1 class="mt-4 text-4xl font-extrabold leading-tight tracking-tight text-[#1d54a0] sm:text-5xl">{{ $title }}</h1>
    @if($lead)<p class="mt-4 max-w-2xl text-lg leading-8 text-slate-600">{{ $lead }}</p>@endif
  </div>
</section>
