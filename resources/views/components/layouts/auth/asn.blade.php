<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">

<head>
    @include('partials.head', ['forceLightMode' => true])
</head>

<body class="min-h-screen bg-neutral-50 antialiased">
    <div class="relative flex h-screen w-full overflow-hidden">
        {{-- Left: brand panel (ASN blue) --}}
        <div class="relative hidden h-full w-1/2 shrink-0 flex-col overflow-hidden p-10 text-white lg:flex">
            <div class="absolute inset-0 bg-gradient-to-br from-[#0b3a6e] via-[#1a5fad] to-[#072845]"></div>
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_top_right,_rgba(201,162,39,0.22),_transparent_55%)]"></div>
            <div class="absolute -top-16 -right-16 h-72 w-72 rounded-full bg-white/10 blur-3xl"></div>
            <div class="absolute -bottom-20 -left-10 h-80 w-80 rounded-full bg-[#c9a227]/15 blur-3xl"></div>

            <a href="{{ route('home') }}"
                class="relative z-20 inline-flex items-center gap-x-2 rounded-full bg-white/10 px-3 py-2 transition-colors hover:bg-white/20"
                aria-label="Kembali ke beranda">
                <svg class="h-5 w-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75V19.5A1.5 1.5 0 006 21h3.75v-4.5A1.5 1.5 0 0111.25 15h1.5A1.5 1.5 0 0114.25 16.5V21H18a1.5 1.5 0 001.5-1.5V9.75" />
                </svg>
                <span class="text-sm font-semibold tracking-tight text-white">Beranda</span>
            </a>

            <div class="absolute top-10 right-10 z-20">
                <div class="inline-flex items-center gap-x-2 rounded-full border border-white/30 bg-white/10 px-4 py-2 backdrop-blur-sm">
                    <span class="relative flex h-2 w-2">
                        <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-[#e8d48b] opacity-75"></span>
                        <span class="relative inline-flex h-2 w-2 rounded-full bg-[#c9a227]"></span>
                    </span>
                    <span class="text-sm font-semibold tracking-wide text-white">ANGGOTA ASN</span>
                </div>
            </div>

            <div class="absolute inset-0 z-10 flex flex-col items-center justify-center px-10 text-center">
                <div class="relative">
                    <div aria-hidden="true" class="absolute left-1/2 top-1/2 -z-10 size-72 -translate-x-1/2 -translate-y-1/2 rounded-full bg-white/10 blur-2xl xl:size-80"></div>
                    <img src="{{ asset('assets/logos/logo-digikop-mark-putih.svg') }}" alt="DIGIKOP KORPRI Banten"
                        width="671" height="574" class="h-32 w-auto drop-shadow-2xl xl:h-40">
                </div>

                <img src="{{ asset('assets/logos/logo-digikop-wordmark-putih.svg') }}" alt=""
                    width="897" height="300" class="mt-8 h-16 w-auto xl:h-20">

                <span aria-hidden="true" class="mt-8 h-px w-16 bg-gradient-to-r from-transparent via-[#e8d48b] to-transparent"></span>

                <h1 class="sr-only">DIGIKOP KORPRI Banten</h1>
                <p class="mx-auto mt-6 max-w-xs text-balance text-xl font-semibold leading-snug text-white xl:text-2xl">
                    Layanan Digital KPRI KORPRI Provinsi Banten
                </p>

                <ul class="mt-8 flex flex-wrap items-center justify-center gap-2" aria-label="Layanan">
                    @foreach (['Simpan Pinjam', 'Pengadaan', 'Kendaraan'] as $layanan)
                        <li class="rounded-full border border-white/20 bg-white/10 px-3.5 py-1.5 text-xs font-semibold tracking-wide text-white backdrop-blur-sm">{{ $layanan }}</li>
                    @endforeach
                </ul>
            </div>
        </div>

        {{-- Right: form --}}
        <div class="flex h-full w-full flex-col overflow-y-auto bg-neutral-50 lg:w-1/2">
            <div class="flex flex-1 flex-col justify-center p-5 sm:p-8 lg:p-10">
                <div class="mb-4 flex items-center justify-between lg:hidden">
                    <a href="{{ route('home') }}"
                        class="inline-flex items-center gap-2 text-sm font-semibold text-[#0b3a6e]">
                        ← Beranda
                    </a>
                    <span class="text-sm font-bold text-[#0b3a6e]">KPRI KORPRI Banten</span>
                </div>
                <div class="mx-auto flex w-full max-w-[480px] flex-col justify-center space-y-5">
                    {{ $slot }}
                </div>
            </div>
            <x-landing.ornament.batik-band variant="1" :fade="false" flush class="h-12 shrink-0 sm:h-16" />
        </div>
    </div>
    @fluxScripts
</body>

</html>
