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
@php $platforms = array_slice(\App\Support\HubLanding::platforms(), 0, 8); @endphp
<div data-splash class="hub-splash-root fixed inset-0 z-[100] items-center justify-center overflow-hidden bg-gradient-to-b from-[#e3effc] via-[#f3f8fe] to-white [clip-path:inset(0)]" role="status" aria-label="Memuat Koperasi Hub">
  <div class="pointer-events-none absolute left-1/2 top-1/2 size-[34rem] -translate-x-1/2 -translate-y-1/2 rounded-full bg-[#9ccaf7]/35 blur-3xl" aria-hidden="true"></div>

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
      <img data-mark src="{{ asset('assets/logos/hub-mark.webp') }}" alt="" width="512" height="512" class="relative size-24 sm:size-28">
    </div>

    <h2 class="mt-5 flex overflow-hidden pb-1 text-4xl font-extrabold tracking-tight text-[#1d54a0] sm:text-5xl" aria-label="Koperasi Hub">
      @foreach(str_split('Koperasi Hub') as $ch)<span data-letter class="inline-block {{ $ch === ' ' ? 'w-3' : '' }}" aria-hidden="true">{{ $ch }}</span>@endforeach
    </h2>
    <p data-fade class="mt-2 text-base text-slate-600 sm:text-lg">Satu pintu digital koperasi Indonesia</p>
    <span class="mt-8 block h-1 w-48 overflow-hidden rounded-full bg-sky-100" aria-hidden="true"><span data-bar class="block h-full origin-left rounded-full bg-[#2872c8]"></span></span>
  </div>

  <button data-skip type="button" class="absolute bottom-6 right-6 inline-flex h-11 items-center rounded-full bg-white/80 px-5 text-sm font-semibold text-[#2872c8] ring-1 ring-sky-200 backdrop-blur transition hover:bg-white">Lewati</button>
</div>
@vite('resources/js/splash.js')
