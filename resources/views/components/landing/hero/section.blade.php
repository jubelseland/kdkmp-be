<section class="relative isolate overflow-hidden bg-gray-900" id="beranda" style="padding-top: calc(var(--banner-height, 0px) + var(--navbar-height, 50px));">
  <img
    src="{{ asset('assets/images/img-gallery-1.jpeg') }}"
    alt="Latar belakang layanan koperasi"
    class="absolute inset-0 -z-20 h-full w-full object-cover"
    fetchpriority="high" />

  <div class="absolute inset-0 -z-10 bg-[#1a0d1b]/75"></div>

  <div class="absolute inset-x-0 -top-40 -z-10 transform-gpu overflow-hidden blur-3xl sm:-top-80" aria-hidden="true">
    <div
      class="relative left-[calc(50%-11rem)] aspect-[1155/678] w-[36.125rem] -translate-x-1/2 rotate-[30deg] bg-gradient-to-tr from-[#A72283] to-purple-400 opacity-30 sm:left-[calc(50%-30rem)] sm:w-[72.1875rem]"
      style="clip-path: polygon(74.1% 44.1%, 100% 61.6%, 97.5% 26.9%, 85.5% 0.1%, 80.7% 2%, 72.5% 32.5%, 60.2% 62.4%, 52.4% 68.1%, 47.5% 58.3%, 45.2% 34.5%, 27.5% 76.7%, 0.1% 64.9%, 17.9% 100%, 27.6% 76.8%, 76.1% 97.7%, 74.1% 44.1%)">
    </div>
  </div>

  <div class="absolute inset-x-0 top-[calc(100%-13rem)] -z-10 transform-gpu overflow-hidden blur-3xl sm:top-[calc(100%-30rem)]" aria-hidden="true">
    <div
      class="relative left-[calc(50%+3rem)] aspect-[1155/678] w-[36.125rem] -translate-x-1/2 bg-gradient-to-tr from-[#A72283] to-purple-400 opacity-30 sm:left-[calc(50%+36rem)] sm:w-[72.1875rem]"
      style="clip-path: polygon(74.1% 44.1%, 100% 61.6%, 97.5% 26.9%, 85.5% 0.1%, 80.7% 2%, 72.5% 32.5%, 60.2% 62.4%, 52.4% 68.1%, 47.5% 58.3%, 45.2% 34.5%, 27.5% 76.7%, 0.1% 64.9%, 17.9% 100%, 27.6% 76.8%, 76.1% 97.7%, 74.1% 44.1%)">
    </div>
  </div>

  <div class="mx-auto max-w-4xl px-6 pb-24 pt-12 text-center sm:pb-36 sm:pt-16 lg:px-8 lg:pb-44 lg:pt-24">
    <div class="mx-auto mb-6 flex w-fit items-center gap-2 rounded-full px-4 py-1.5 text-sm font-semibold text-white ring-1 ring-white/30 backdrop-blur">
      Terintegrasi dengan
      <x-landing.simkopdes.logo size="sm" variant="light" loading="eager" />
    </div>

    <h1 class="text-4xl font-bold tracking-tight text-white sm:text-6xl">
      Koperasi
      <span class="block text-purple-200">Kabupaten Tangerang</span>
    </h1>

    <p class="mt-6 text-lg leading-8 text-gray-200">
      Melayani kebutuhan anggota dan masyarakat umum melalui layanan simpan pinjam, marketplace, dan fitur digital yang profesional, cepat, dan transparan.
    </p>

    <div class="mt-10 flex flex-col items-center justify-center gap-4 sm:flex-row sm:gap-x-6">
      <x-landing.download.play-store-badge
        :href="config('app.mobile_apps.member')"
        size="lg"
        loading="eager"
        label="Unduh aplikasi anggota di Google Play"
      />
      <a href="{{ route('onboarding') }}" class="text-lg font-semibold leading-6 text-white hover:text-purple-200 transition">
        Masuk / Daftar<span aria-hidden="true">→</span>
      </a>
    </div>
  </div>
</section>