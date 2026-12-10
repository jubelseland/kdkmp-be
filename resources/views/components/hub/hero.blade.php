@props(['stats', 'tenants' => []])
@php
  $fmt = fn (int $n) => \App\Support\HubLanding::number($n);
  $rows = [
    [$stats['cooperatives'], 'Koperasi Berbadan Hukum'],
    [$stats['members'], 'Anggota Terverifikasi'],
    [$stats['male'], 'Anggota Laki-Laki'],
    [$stats['female'], 'Anggota Perempuan'],
  ];
@endphp
@once
@push('styles')
<style>
  /* Logo platform beredar mengikuti lingkaran putus-putus; tiap logo diputar balik agar tetap tegak. */
  @keyframes hub-spin { to { transform: rotate(360deg); } }
  .hub-ring { animation: hub-spin var(--dur) linear infinite; animation-direction: var(--ring-dir, normal); }
  .hub-chip { animation: hub-spin var(--dur) linear infinite; animation-direction: var(--chip-dir, reverse); }
  .hub-orbit:has(.hub-chip:hover, .hub-chip:focus-visible) :is(.hub-ring, .hub-chip) { animation-play-state: paused; }
  /* orbit memudar halus hanya di tepi atas dan bawah hero */
  .hub-orbit { -webkit-mask-image: linear-gradient(180deg, transparent 0, #000 9%, #000 62%, transparent 100%); mask-image: linear-gradient(180deg, transparent 0, #000 9%, #000 62%, transparent 100%); }
  @media (prefers-reduced-motion: reduce) { .hub-ring, .hub-chip { animation: none; } }
</style>
@endpush
@endonce
<section id="beranda" class="relative isolate overflow-hidden bg-gradient-to-b from-[#e3effc] via-[#f3f8fe] to-white pb-52 pt-36 text-center sm:pt-44 lg:pb-64">
  {{-- Lingkaran putus-putus selaras dengan tengah headline, memudar ke tepi --}}
  <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[46rem] [mask-image:radial-gradient(ellipse_at_50%_42%,black_30%,transparent_72%)]" aria-hidden="true">
    @foreach([34, 52, 72, 96] as $d)
      <span class="absolute left-1/2 top-[22rem] -translate-x-1/2 -translate-y-1/2 rounded-full border border-dashed border-[#8bb4e0]/70" style="width: {{ $d }}rem; height: {{ $d }}rem"></span>
    @endforeach
    <span class="absolute left-1/2 top-[22rem] size-[26rem] -translate-x-1/2 -translate-y-1/2 rounded-full bg-[#9ccaf7]/30 blur-3xl"></span>
  </div>

  {{-- Logo platform beredar di atas dua lingkaran putus-putus, arah berlawanan; nama tampil saat hover atau fokus --}}
  @php
    $rings = [[72, '110s', 'normal', 'reverse', [0, 45, 90, 135, 180, 225, 270, 315]]];
    $platforms = \App\Support\HubLanding::platforms();
    $n = 0;
  @endphp
  <div class="hub-orbit absolute inset-x-0 top-0 z-0 hidden h-[40rem] overflow-hidden xl:block">
    @foreach($rings as [$d, $dur, $rdir, $cdir, $angles])
      <div class="hub-ring absolute left-1/2 top-[22rem]" style="width: {{ $d }}rem; height: {{ $d }}rem; margin: -{{ $d / 2 }}rem 0 0 -{{ $d / 2 }}rem; --dur: {{ $dur }}; --ring-dir: {{ $rdir }}">
        @foreach($angles as $a)
          @php $t = $platforms[$n] ?? null; $n++; @endphp
          @continue(! $t)
          @php $w = ($t['wide'] ?? false) ? 6 : 4; @endphp
          <span class="absolute left-1/2 top-1/2" style="width: {{ $w }}rem; height: 4rem; margin: -2rem 0 0 -{{ $w / 2 }}rem; transform: rotate({{ $a }}deg) translateX({{ $d / 2 }}rem) rotate(-{{ $a }}deg)">
            <button type="button" style="--dur: {{ $dur }}; --chip-dir: {{ $cdir }}"
              class="hub-chip group relative flex size-full items-center justify-center rounded-2xl bg-white p-2.5 shadow-md shadow-sky-900/10 ring-1 ring-sky-100 focus-visible:outline-2 focus-visible:outline-[#2872c8]"
              aria-label="{{ $t['name'] }}">
              <img src="{{ $t['logo'] }}" alt="" width="96" height="96" loading="lazy" class="size-full object-contain">
              <span role="tooltip" class="pointer-events-none absolute -top-11 left-1/2 z-30 w-max max-w-[15rem] -translate-x-1/2 rounded-lg bg-[#1d54a0] px-3 py-1.5 text-center text-xs font-semibold leading-snug text-white opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100">{{ $t['name'] }}</span>
            </button>
          </span>
        @endforeach
      </div>
    @endforeach
  </div>

  <div class="relative z-10 mx-auto max-w-4xl px-4">
    <h1 data-reveal data-reveal-delay="80" class=" text-4xl font-extrabold leading-[1.08] tracking-tight text-[#1d54a0] sm:text-6xl lg:text-7xl">
      Satu pintu digital<br>untuk <span class="bg-gradient-to-r from-[#f0a500] to-[#ffc61a] bg-clip-text text-transparent">koperasi Indonesia.</span>
    </h1>
    <p data-reveal data-reveal-delay="160" class="mx-auto mt-6 max-w-2xl text-lg leading-8 text-slate-600">Anggota, simpan pinjam, usaha, dan laporan dalam satu aplikasi. Tiap koperasi punya portal sendiri.</p>
    <div data-reveal data-reveal-delay="240" class="mt-9 flex flex-col items-center justify-center gap-3 sm:flex-row">
      <a href="{{ config('app.mobile_apps.member') }}" target="_blank" rel="noopener" class="inline-flex h-12 items-center justify-center rounded-full bg-[#2872c8] px-8 text-base font-bold text-white shadow-lg shadow-[#2872c8]/25 transition hover:bg-[#1f62b4]">Download Aplikasi</a>
      <a href="#koperasi" class="inline-flex h-12 items-center justify-center rounded-full bg-white px-8 text-base font-semibold text-[#2872c8] ring-1 ring-sky-200 transition hover:bg-sky-50">Jelajahi Koperasi</a>
    </div>
  </div>

  {{-- Logo platform untuk layar di bawah xl (di xl tampil melayang di tepi) --}}
  <ul class="relative z-10 mx-auto mt-10 flex max-w-md flex-wrap items-center justify-center gap-2.5 px-4 xl:hidden" aria-label="Platform dan program koperasi">
    @foreach(array_slice(\App\Support\HubLanding::platforms(), 0, 6) as $t)
      <li class="flex h-12 items-center justify-center rounded-xl bg-white p-1.5 ring-1 ring-sky-100 {{ ($t['wide'] ?? false) ? 'w-24' : 'w-12' }}"><img src="{{ $t['logo'] }}" alt="{{ $t['name'] }}" title="{{ $t['name'] }}" width="64" height="48" loading="lazy" class="size-full object-contain"></li>
    @endforeach
  </ul>

  {{-- Statistik tipis --}}
  <dl data-reveal data-reveal-delay="320" class="relative z-10 mx-auto mt-14 grid max-w-4xl grid-cols-2 gap-y-6 px-4 sm:grid-cols-4">
    @foreach($rows as [$value, $label])
      <div class="px-3 sm:border-l sm:border-sky-900/15 {{ $loop->first ? 'sm:border-l-0' : '' }}">
        <dd class="text-3xl font-extrabold tabular-nums tracking-tight text-[#1d54a0] sm:text-4xl">
          <span class="sr-only">{{ $fmt($value) }}</span>
          <span aria-hidden="true" data-countup="{{ $value }}">{{ $fmt($value) }}</span>
        </dd>
        <dt class="mt-1 text-sm leading-snug text-slate-600">{{ $label }}</dt>
      </div>
    @endforeach
  </dl>
</section>
