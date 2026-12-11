@props(['stats'])
{{-- Banner berisi angka nyata dari database, bukan klaim tetap. --}}
<section class="bg-white px-4 pb-4 pt-2 sm:pb-6" aria-label="Ringkasan Koperasi Hub">
  <div class="relative mx-auto max-w-6xl overflow-hidden rounded-3xl bg-[#2872c8] px-6 py-8 sm:px-10 sm:py-10">
    <img src="{{ asset('assets/logos/hub-mark.webp') }}" alt="" width="512" height="512" loading="lazy" aria-hidden="true"
      class="pointer-events-none absolute -right-10 -top-16 w-72 max-w-none opacity-[0.14] sm:-right-6 sm:w-96">
    <div class="relative flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
      <div class="max-w-xl">
        <h2 class="text-2xl font-extrabold leading-tight text-white sm:text-3xl">Satu aplikasi untuk pengurus, anggota, dan masyarakat</h2>
        <p class="mt-3 text-base leading-7 text-sky-50 sm:text-lg">Unduh aplikasi Koperasi Hub dan kelola keanggotaan dari ponsel.</p>
      </div>
      <dl class="grid shrink-0 grid-cols-3 gap-6 sm:gap-10">
        @foreach([[$stats['cooperatives'], 'Koperasi'], [$stats['members'], 'Anggota'], [$stats['villages'], 'Desa/kelurahan']] as [$v, $l])
          <div>
            <dd class="text-3xl font-extrabold tabular-nums text-[#ffd34d] sm:text-4xl">{{ \App\Support\HubLanding::number((int) $v) }}</dd>
            <dt class="mt-1 text-sm font-medium text-sky-50">{{ $l }}</dt>
          </div>
        @endforeach
      </dl>
    </div>
  </div>
</section>
