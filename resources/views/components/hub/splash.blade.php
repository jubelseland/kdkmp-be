@props(['title' => 'Koperasi Hub', 'tagline' => 'Satu pintu digital koperasi Indonesia', 'mark' => null, 'orbit' => true, 'tile' => false])
{{-- Splash tampil di setiap pemuatan beranda. Class "hub-splash" dipasang skrip di <head> kecuali pengguna memilih reduce motion. --}}
@push('styles')
<script>
  (function () {
    try {
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      document.documentElement.classList.add('hub-splash');
    } catch (e) {}
  })();
</script>
<style>
  .hub-splash-root { display: none; }
  html.hub-splash { overflow: hidden; }
  html.hub-splash .hub-splash-root { display: flex; }
</style>
@endpush
@php
  $platforms = $orbit ? array_slice(\App\Support\HubLanding::platforms(), 0, 8) : [];
  $mark = $mark ?: asset('assets/logos/hub-mark.webp');
@endphp
<div data-splash class="hub-splash-root fixed inset-0 z-[100] items-center justify-center overflow-hidden bg-gradient-to-b from-[#e3effc] via-[#f3f8fe] to-white [clip-path:inset(0)]" role="status" aria-label="Memuat Koperasi Hub">
  <div class="pointer-events-none absolute left-1/2 top-1/2 size-[44rem] max-w-[140vw] -translate-x-1/2 -translate-y-1/2 bg-[radial-gradient(closest-side,rgba(156,202,247,0.45),rgba(156,202,247,0.18)_55%,transparent)]" aria-hidden="true"></div>

  <div data-stage class="relative flex flex-col items-center px-6 text-center">
    <div data-box class="relative flex size-[min(78vw,28rem,52vh)] items-center justify-center">
      {{-- lingkaran orbit --}}
      <span data-orbit class="absolute rounded-full border border-dashed border-[#8bb4e0]" aria-hidden="true"></span>
      <span data-orbit class="absolute scale-[0.62] rounded-full border border-[#cfe4fa]" aria-hidden="true"></span>
      {{-- logo platform mengorbit --}}
      <div data-ring class="absolute inset-0 flex items-center justify-center" aria-hidden="true">
        @foreach($platforms as $p)
          <span data-chip class="absolute flex h-11 items-center justify-center rounded-xl bg-white p-1.5 shadow-md shadow-sky-900/10 ring-1 ring-sky-100 sm:h-12 {{ ($p['wide'] ?? false) ? 'w-20 sm:w-24' : 'w-11 sm:w-12' }}"><img src="{{ $p['logo'] }}" alt="" class="size-full object-contain"></span>
        @endforeach
      </div>
      @if($tile)
        <span data-mark class="relative flex size-28 items-center justify-center rounded-3xl bg-white p-3 shadow-[0_12px_32px_-12px_rgba(40,114,200,0.35)] sm:size-32"><img src="{{ $mark }}" alt="" class="size-full object-contain"></span>
      @else
        <img data-mark src="{{ $mark }}" alt="" width="512" height="512" class="relative size-24 sm:size-28">
      @endif
    </div>

    <h2 class="mt-5 flex max-w-xl flex-wrap justify-center gap-x-3 text-balance pb-1 text-3xl font-extrabold tracking-tight text-[#1d54a0] sm:text-5xl" aria-label="{{ $title }}">
      @foreach(explode(' ', $title) as $word)<span class="inline-flex overflow-hidden whitespace-nowrap pb-1" aria-hidden="true">@foreach(mb_str_split($word) as $ch)<span data-letter class="inline-block">{{ $ch }}</span>@endforeach</span>@endforeach
    </h2>
    <p data-fade class="mt-2 text-base text-slate-600 sm:text-lg">{{ $tagline }}</p>
    <span class="mt-8 block h-1 w-48 overflow-hidden rounded-full bg-sky-100" aria-hidden="true"><span data-bar class="block h-full origin-left rounded-full bg-[#2872c8]"></span></span>
  </div>

  <button data-skip type="button" class="absolute bottom-6 right-6 inline-flex h-11 items-center rounded-full bg-white/80 px-5 text-sm font-semibold text-[#2872c8] ring-1 ring-sky-200 backdrop-blur transition hover:bg-white">Lewati</button>
</div>
@vite('resources/js/splash.js')
