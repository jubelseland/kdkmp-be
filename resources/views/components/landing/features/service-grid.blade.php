@php
$all = \App\Support\LandingServices::all();
$featured = $all[0];
$others = array_slice($all, 1);

// Ikon sederhana per layanan, digambar sebagai garis 1.7 agar terbaca di ukuran kecil.
$icons = [
    'simpan-pinjam' => '<rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10.5h18"/><path d="M16.5 15h1.5"/><path d="M6 6V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v1"/>',
    'pengadaan-barang-jasa' => '<path d="M21 8 12 3 3 8v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5"/><path d="M12 13v8"/>',
    'kepemilikan-kendaraan' => '<path d="M5 17H3.5v-5L5.6 6.8A1 1 0 0 1 6.5 6h11a1 1 0 0 1 .9.8L20.5 12v5H19"/><circle cx="7.5" cy="17" r="2"/><circle cx="16.5" cy="17" r="2"/><path d="M3.5 12h17"/>',
    'cleaning-service' => '<path d="M4 21V5a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v16"/><path d="M14 9h5a1 1 0 0 1 1 1v11"/><path d="M3 21h18"/><path d="M8 8h2M8 12h2M8 16h2"/>',
];

// Kotak pendukung putih agar layanan utama (navy) tetap menjadi pusat perhatian.
$tones = [
    'bg-white ring-[#cfdced]',
    'bg-white ring-[#cfdced]',
    'bg-white ring-[#cfdced]',
];
@endphp

<section class="relative isolate overflow-hidden bg-[#dde8f5] py-20 sm:py-28" id="layanan">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -bottom-24 -left-24 w-[30rem] rotate-180 opacity-[0.13]" aria-hidden="true">

  <div class="mx-auto max-w-7xl px-6 lg:px-8">
    <div data-reveal class="max-w-3xl">
      <h2 class="text-lg font-semibold leading-7 text-[#1a5fad]">Layanan</h2>
      <p class="mt-3 text-balance text-4xl font-bold tracking-tight text-[#0b3a6e] sm:text-5xl lg:leading-[1.08]">
        Apa yang bisa Anda ajukan sebagai anggota
      </p>
      <p class="mt-6 text-lg leading-8 text-slate-600 sm:text-xl sm:leading-9">
        Empat layanan utama KPRI KORPRI Banten. Detail syarat dan kuota mengikuti kebijakan pengurus yang berlaku.
      </p>
    </div>

    <div class="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:gap-5">
      {{-- Layanan utama: kotak terbesar karena paling sering diajukan anggota --}}
      <article id="{{ $featured['slug'] }}" data-reveal
        class="relative isolate flex scroll-mt-28 flex-col overflow-hidden rounded-2xl bg-[#0b3a6e] p-7 text-white sm:col-span-2 sm:p-10 lg:row-span-2">
        <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
          class="pointer-events-none absolute -bottom-16 -right-20 -z-10 w-[24rem] max-w-none opacity-60 sm:w-[28rem]">

        <div class="flex items-center justify-between">
          <span class="flex size-14 items-center justify-center rounded-xl bg-[#c9a227] text-[#072845]">
            <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$featured['slug']] !!}</svg>
          </span>
          <p class="text-5xl font-extrabold tabular-nums leading-none text-[#c9a227]">01</p>
        </div>

        <h3 class="mt-8 text-3xl font-bold tracking-tight sm:text-4xl">{{ $featured['title'] }}</h3>
        <p class="mt-4 max-w-md text-lg leading-8 text-slate-100">{{ $featured['description'] }}</p>

        <ul class="mt-8 divide-y divide-white/20 border-y border-white/20">
          @foreach($featured['points'] as $point)
          <li class="py-4 text-lg leading-7 text-white">{{ $point }}</li>
          @endforeach
        </ul>

        <div class="mt-auto pt-10">
          <a href="{{ route('register') }}"
            class="inline-flex h-12 w-fit items-center justify-center rounded-md bg-[#c9a227] px-6 text-base font-semibold text-[#072845] transition hover:bg-[#e8d48b]">
            Daftar untuk mengajukan
          </a>
        </div>
      </article>

      @foreach($others as $service)
      <article id="{{ $service['slug'] }}" data-reveal data-reveal-delay="{{ ($loop->index + 1) * 100 }}"
        class="flex scroll-mt-28 flex-col rounded-2xl p-7 ring-1 sm:p-8 {{ $tones[$loop->index] }} {{ $loop->first ? 'sm:col-span-2 lg:col-span-2' : '' }}">
        <div class="flex items-center justify-between">
          <span class="flex size-14 items-center justify-center rounded-xl bg-[#0b3a6e] text-white">
            <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$service['slug']] !!}</svg>
          </span>
          <p class="text-4xl font-extrabold tabular-nums leading-none text-[#8a6d10]">0{{ $loop->index + 2 }}</p>
        </div>
        <h3 class="mt-7 text-2xl font-bold tracking-tight text-[#0b3a6e] sm:text-3xl lg:text-[1.65rem] lg:leading-tight">{{ $service['title'] }}</h3>
        <p class="mt-3 text-lg leading-8 text-slate-700">{{ $service['description'] }}</p>
      </article>
      @endforeach
    </div>
  </div>
</section>
