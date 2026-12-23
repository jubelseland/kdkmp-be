<!DOCTYPE html>
<html lang="id" class="h-full">

<head>
    @include('partials.head')
    <title>403 — Akses ditolak | {{ config('app.name') }}</title>
    <style>
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50%       { transform: translateY(-10px); }
        }
        @media (min-width: 768px) {
            .maskot-float { animation: float 4s ease-in-out infinite; }
        }
    </style>
</head>

<body class="h-full">

    @php
        $rawMessage = $exception->getMessage();
        $genericMessages = [
            '',
            'Forbidden',
            'HTTP 403 Forbidden',
            'This action is unauthorized.',
        ];
        $detailMessage = in_array($rawMessage, $genericMessages, true)
            ? null
            : $rawMessage;

        // Hindari previous URL aset statis (mis. sw.js dari service worker).
        $previousUrl = url()->previous();
        $backUrl = \App\Support\SafeIntendedUrl::isSafe($previousUrl) ? $previousUrl : route('home');
    @endphp

    <div class="relative flex min-h-[100dvh] flex-col items-center justify-center overflow-hidden bg-gradient-to-br from-[#0b3a6e] via-[#0b3a6e] to-[#072845]"
         style="min-height: 100vh">

        <div class="pointer-events-none absolute -top-16 -left-16 h-56 w-56 rounded-full bg-white/10 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-16 -right-16 h-56 w-56 rounded-full bg-white/10 blur-3xl"></div>

        <a href="{{ route('home') }}"
           class="absolute top-4 left-4 z-20 inline-flex items-center gap-1.5 rounded-full
                  bg-white/15 px-3 py-1.5 text-xs font-semibold text-white
                  backdrop-blur-sm transition hover:bg-white/25">
            <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12
                         M4.5 9.75V19.5A1.5 1.5 0 006 21h3.75v-4.5A1.5 1.5 0 0111.25 15h1.5
                         A1.5 1.5 0 0114.25 16.5V21H18a1.5 1.5 0 001.5-1.5V9.75" />
            </svg>
            Beranda
        </a>

        <div class="absolute top-4 right-4 z-20 inline-flex items-center gap-1.5 rounded-full
                    border border-white/30 bg-white/10 px-3 py-1.5 backdrop-blur-sm">
            <span class="text-xs font-black tracking-wider text-white">403</span>
        </div>

        <div class="relative z-10 flex max-w-lg flex-col items-center gap-4 px-6 py-8 text-center sm:gap-5 lg:px-10">

            <h1 class="order-1 text-3xl font-extrabold leading-tight tracking-tight text-white drop-shadow sm:text-5xl lg:text-6xl xl:text-7xl">
                Akses ditolak
            </h1>

            <div class="maskot-float order-2">
                <img src="{{ asset('assets/logos/logo-digikop-mark-putih.svg') }}"
                     alt=""
                     class="h-24 w-auto drop-shadow-2xl sm:h-32 md:h-40 lg:h-48">
            </div>

            <div class="order-3 space-y-1">
                <p class="text-sm text-blue-100/90 sm:text-base">
                    @if ($detailMessage)
                        {{ $detailMessage }}
                    @else
                        Anda tidak memiliki izin untuk membuka halaman ini atau melakukan aksi apapun. Hubungi administrator jika menurut Anda ini kesalahan.
                    @endif
                </p>
            </div>

            <div class="order-4 flex flex-wrap items-center justify-center gap-3">
                <a href="{{ $backUrl }}"
                   class="inline-flex items-center justify-center gap-1.5 rounded-xl
                          border-2 border-white/60 bg-white/10 px-6 py-2.5 text-sm font-bold text-white
                          backdrop-blur-sm transition hover:bg-white/20
                          focus:outline-none focus:ring-2 focus:ring-white focus:ring-offset-2 focus:ring-offset-[#0b3a6e]
                          sm:px-7 sm:py-3">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                    </svg>
                    Kembali
                </a>

                @auth
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center justify-center gap-1.5 rounded-xl
                                       border-2 border-white bg-white px-6 py-2.5 text-sm font-bold text-red-700
                                       transition hover:bg-red-50
                                       focus:outline-none focus:ring-2 focus:ring-white focus:ring-offset-2 focus:ring-offset-red-700
                                       sm:px-7 sm:py-3">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75" />
                            </svg>
                            Keluar
                        </button>
                    </form>
                @endauth
            </div>
        </div>
    </div>

    @fluxScripts
</body>
</html>
