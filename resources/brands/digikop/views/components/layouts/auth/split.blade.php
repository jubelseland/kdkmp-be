<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">

<head>
    @include('partials.head', ['forceLightMode' => true])
</head>

<body class="min-h-screen bg-neutral-50 antialiased">
    <div class="relative flex h-screen w-full overflow-hidden">
        <!-- Left Side (Fixed) -->
        @php
            $isKdkmp = \App\Support\AuthPortal::fromRequest() === \App\Support\AuthPortal::KDKMP;
            $gradientClass = $isKdkmp
                ? 'bg-gradient-to-br from-red-600 via-red-700 to-rose-900'
                : 'bg-gradient-to-br from-[#0b3a6e] to-blue-800';
            $accentColor = $isKdkmp ? '#e20e1a' : '#0b3a6e';
        @endphp
        <div class="bg-muted relative hidden w-1/2 h-full flex-col p-10 text-white lg:flex overflow-hidden shrink-0">
            <!-- Dynamic Gradient Background -->
            <div class="absolute inset-0 {{ $gradientClass }}"></div>

            <!-- Decorative Elements -->
            <div class="absolute inset-0">
                <div class="absolute top-0 right-0 w-96 h-96 bg-white opacity-30 rounded-full blur-3xl transform translate-x-1/2 -translate-y-1/2"></div>
                <div class="absolute bottom-0 left-0 w-96 h-96 bg-white opacity-30 rounded-full blur-3xl transform -translate-x-1/2 translate-y-1/2"></div>
                <div class="absolute bottom-0 right-0 w-96 h-96 bg-white opacity-20 rounded-full translate-x-1/3 translate-y-1/3"></div>
            </div>

            <!-- Home Icon + Text (back to landing) -->
            <a href="{{ route('home') }}" class="relative z-20 inline-flex items-center gap-x-2 rounded-full bg-white/10 hover:bg-white/20 px-3 py-2 transition-colors"
                aria-label="Kembali ke beranda">
                <svg class="h-5 w-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75V19.5A1.5 1.5 0 006 21h3.75v-4.5A1.5 1.5 0 0111.25 15h1.5A1.5 1.5 0 0114.25 16.5V21H18a1.5 1.5 0 001.5-1.5V9.75" />
                </svg>
                <span class="text-sm font-semibold text-white tracking-tight">
                    Beranda
                </span>
            </a>

            <!-- Badge Portal Admin (Top Right) -->
            <div class="absolute top-10 right-10 z-20">
                <div class="inline-flex items-center gap-x-2 rounded-full border border-white/30 bg-white/10 backdrop-blur-sm px-4 py-2">
                    <span class="relative flex h-2 w-2">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-white opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-white"></span>
                    </span>
                    <span class="text-sm font-semibold text-white tracking-wide">PORTAL ADMIN</span>
                </div>
            </div>

            <!-- Maskot Center -->
            <div class="absolute inset-0 flex items-center justify-center z-10">
                <img src="{{ asset('assets/logos/logo-digikop-mark-putih.svg') }}"
                    alt="DIGIKOP KORPRI Banten"
                    class="w-68 h-auto drop-shadow-2xl animate-bounce-slow">
            </div>
        </div>

        <!-- Right Side (Scrollable) -->
        <div class="w-full lg:w-1/2 h-full overflow-y-auto bg-neutral-50">
            <div class="flex min-h-full items-center justify-center p-8 lg:p-12">
                <div class="mx-auto flex w-full flex-col justify-center space-y-6 sm:w-[450px]">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </div>
    @fluxScripts
</body>

</html>