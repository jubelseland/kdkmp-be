<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">

<head>
    @include('partials.head', ['forceLightMode' => true, 'hubIcons' => true])
</head>

<body class="min-h-screen bg-neutral-50 antialiased">
    <div class="relative flex h-screen w-full overflow-hidden">
        {{-- Left: brand panel (ASN blue) --}}
        <div class="relative hidden h-full w-1/2 shrink-0 flex-col overflow-hidden p-10 text-[#1d54a0] lg:flex">
            <div class="absolute inset-0 bg-gradient-to-br from-[#e3effc] via-[#cfe4fa] to-[#a9d0f6]"></div>
            <div class="absolute -top-16 -right-16 h-72 w-72 rounded-full bg-white/60 blur-3xl"></div>

            <a href="{{ route('home') }}"
                class="relative z-20 inline-flex items-center gap-x-2 rounded-full bg-white/70 px-3 py-2 transition-colors hover:bg-white"
                aria-label="Kembali ke beranda">
                <svg class="h-5 w-5 text-[#2872c8]" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75V19.5A1.5 1.5 0 006 21h3.75v-4.5A1.5 1.5 0 0111.25 15h1.5A1.5 1.5 0 0114.25 16.5V21H18a1.5 1.5 0 001.5-1.5V9.75" />
                </svg>
                <span class="text-sm font-semibold tracking-tight text-[#1d54a0]">Beranda</span>
            </a>

            <div class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-6 px-10 text-center">
                <img src="{{ asset('assets/logos/hub-mark.webp') }}" alt="Lambang Koperasi Hub" width="512" height="512" class="h-40 w-auto  xl:h-48">
                <div>
                    <p class="text-sm font-semibold tracking-wide text-[#2872c8]">Koperasi Hub</p>
                    <h1 class="mt-2 text-3xl font-bold text-[#1d54a0] xl:text-4xl">
                        Satu Pintu Digital Koperasi Indonesia
                    </h1>
                    <p class="mx-auto mt-3 max-w-md text-sm leading-6 text-slate-600">
                        Keanggotaan, simpan pinjam, usaha, dan laporan koperasi dalam satu aplikasi.
                    </p>
                </div>
            </div>
        </div>

        {{-- Right: form --}}
        <div class="flex h-full w-full flex-col overflow-y-auto bg-neutral-50 lg:w-1/2">
            <div class="flex flex-1 flex-col justify-center p-5 sm:p-8 lg:p-10">
                <div class="mb-4 flex items-center justify-between lg:hidden">
                    <a href="{{ route('home') }}"
                        class="inline-flex items-center gap-2 text-sm font-semibold text-[#2872c8]">
                        ← Beranda
                    </a>
                    <span class="text-sm font-bold text-[#2872c8]">Koperasi Hub</span>
                </div>
                <div class="mx-auto flex w-full max-w-[480px] flex-col justify-center space-y-5">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </div>
    @fluxScripts
</body>

</html>
