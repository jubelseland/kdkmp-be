<!DOCTYPE html>
<html lang="id" class="h-full">

<head>
    @include('partials.head')
    <title>Onboarding — {{ config('app.name') }}</title>
    <style>
        /* Expand animation hanya di desktop */
        @media (min-width: 1024px) {
            .panel-expand {
                transition: flex 0.5s cubic-bezier(0.4, 0, 0.2, 1);
            }
            .panel-expand:hover { flex: 1.4; }
        }

        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50%       { transform: translateY(-10px); }
        }
        /* Nonaktifkan animasi di mobile agar tidak makan baterai */
        @media (min-width: 768px) {
            .maskot-float       { animation: float 4s ease-in-out infinite; }
            .maskot-float-delay { animation: float 4s ease-in-out 0.6s infinite; }
        }
    </style>
</head>

<body class="h-full">
    <div class="relative flex min-h-dvh flex-col lg:flex-row">

        <div class="panel-expand relative flex flex-auto flex-col items-center justify-center overflow-hidden pt-14 pb-6 lg:flex-1 lg:pt-0 lg:pb-0
                    bg-gradient-to-br from-red-600 via-red-700 to-rose-900
                    cursor-pointer border-b-2 border-white/20 lg:border-b-0 lg:border-r-2"
             onclick="window.location='{{ route('portal.kdkmp.login') }}'">

            <div class="pointer-events-none absolute -top-16 -left-16 h-56 w-56 rounded-full bg-white/10 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-16 -right-16 h-56 w-56 rounded-full bg-white/10 blur-3xl"></div>

            <a href="{{ route('home') }}" onclick="event.stopPropagation()"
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
                <span class="relative flex h-2 w-2 shrink-0">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-white opacity-75"></span>
                    <span class="relative inline-flex h-2 w-2 rounded-full bg-white"></span>
                </span>
                <span class="text-xs font-bold tracking-wider text-white">KDKMP</span>
            </div>

            <div class="relative z-10 flex flex-col items-center gap-3 px-6 py-4 text-center
                        sm:gap-4 lg:gap-5 lg:px-10">

                <div class="maskot-float max-lg:[@media(max-height:740px)]:hidden">
                    <img src="{{ asset('assets/logos/logo-maskot.webp') }}"
                         alt="Maskot KDKMP"
                         class="h-24 w-auto drop-shadow-2xl sm:h-32 md:h-40 lg:h-48 xl:h-56">
                </div>

                <div class="space-y-0.5">
                    <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-red-200 sm:text-xs">Portal</p>
                    <h2 class="text-xl font-extrabold leading-tight text-white drop-shadow
                               sm:text-2xl lg:text-3xl xl:text-4xl">
                        Koperasi Merah Putih
                    </h2>
                    <p class="text-xs text-red-100/80 sm:text-sm">KDKMP Kabupaten Tangerang</p>
                </div>

                <div class="flex flex-row gap-2 sm:gap-3">
                    <a href="{{ route('portal.kdkmp.login') }}" onclick="event.stopPropagation()"
                       class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-white
                              px-5 py-2.5 text-sm font-bold text-red-700 shadow-lg transition
                              hover:bg-red-50 hover:shadow-red-200/50
                              focus:outline-none focus:ring-2 focus:ring-white focus:ring-offset-2 focus:ring-offset-red-700
                              sm:px-7 sm:py-3">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5
                                     A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15
                                     M12 9l-3 3m0 0l3 3m-3-3h12.75" />
                        </svg>
                        Masuk
                    </a>
                    <a href="{{ route('portal.kdkmp.register') }}" onclick="event.stopPropagation()"
                       class="inline-flex items-center justify-center gap-1.5 rounded-xl
                              border-2 border-white/60 bg-white/10 px-5 py-2.5 text-sm font-bold text-white
                              backdrop-blur-sm transition hover:bg-white/20
                              focus:outline-none focus:ring-2 focus:ring-white focus:ring-offset-2 focus:ring-offset-red-700
                              sm:px-7 sm:py-3">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0
                                     3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109
                                     A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.766z" />
                        </svg>
                        Daftar
                    </a>
                </div>
            </div>

            <div class="relative z-20 flex justify-center px-6 [@media(min-width:1024px)_and_(min-height:700px)]:absolute [@media(min-width:1024px)_and_(min-height:700px)]:inset-x-0 [@media(min-width:1024px)_and_(min-height:700px)]:bottom-6" onclick="event.stopPropagation()">
                <div class="flex w-fit items-center gap-2 rounded-full px-4 py-1.5 text-sm font-semibold text-white ring-1 ring-white/30 backdrop-blur">
                    Terintegrasi dengan
                    <x-landing.simkopdes.logo size="sm" variant="light" />
                </div>
            </div>
        </div>

        {{-- Divider desktop: garis vertikal + badge di tengah --}}
        <div class="relative z-30 hidden shrink-0 lg:flex lg:w-0 lg:flex-col lg:items-center lg:justify-center">
            <div class="h-full w-px bg-white/25"></div>
            <div class="absolute flex h-11 w-11 items-center justify-center rounded-full
                        bg-white shadow-xl ring-4 ring-white/20">
                <span class="text-[10px] font-black tracking-tight text-gray-500">ATAU</span>
            </div>
        </div>

        {{-- Divider mobile/tablet: garis horizontal + badge di tengah --}}
        <div class="relative z-30 shrink-0 lg:hidden" style="height:0; overflow:visible">
            <div class="absolute inset-x-0 top-0 border-t border-white/25"></div>
            <div class="absolute left-1/2 top-0 -translate-x-1/2 -translate-y-1/2
                        flex h-9 w-9 items-center justify-center rounded-full
                        bg-white shadow-xl ring-4 ring-white/20">
                <span class="text-[9px] font-black tracking-tight text-gray-500">ATAU</span>
            </div>
        </div>

        <div class="panel-expand relative flex flex-auto flex-col items-center justify-center overflow-hidden pt-14 pb-6 lg:flex-1 lg:pt-0 lg:pb-0
                    bg-gradient-to-br from-violet-600 via-violet-700 to-purple-900
                    cursor-pointer"
             onclick="window.location='{{ route('portal.general.login') }}'">

            <div class="pointer-events-none absolute -top-16 -right-16 h-56 w-56 rounded-full bg-white/10 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-16 -left-16 h-56 w-56 rounded-full bg-white/10 blur-3xl"></div>

            <a href="{{ route('home') }}" onclick="event.stopPropagation()"
               class="absolute top-4 left-4 z-20 inline-flex items-center gap-1.5 rounded-full
                      bg-white/15 px-3 py-1.5 text-xs font-semibold text-white
                      backdrop-blur-sm transition hover:bg-white/25 lg:hidden">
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
                <span class="relative flex h-2 w-2 shrink-0">
                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-white opacity-75"></span>
                    <span class="relative inline-flex h-2 w-2 rounded-full bg-white"></span>
                </span>
                <span class="text-xs font-bold tracking-wider text-white">UMUM</span>
            </div>

            <div class="relative z-10 flex flex-col items-center gap-3 px-6 py-4 text-center
                        sm:gap-4 lg:gap-5 lg:px-10">

                <div class="maskot-float-delay max-lg:[@media(max-height:740px)]:hidden">
                    <img src="{{ asset('assets/logos/logo-maskot.webp') }}"
                         alt="Maskot Koperasi Umum"
                         class="h-24 w-auto drop-shadow-2xl sm:h-32 md:h-40 lg:h-48 xl:h-56">
                </div>

                <div class="space-y-0.5">
                    <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-violet-200 sm:text-xs">Portal</p>
                    <h2 class="text-xl font-extrabold leading-tight text-white drop-shadow
                               sm:text-2xl lg:text-3xl xl:text-4xl">
                        Koperasi Eksisting
                    </h2>
                    <p class="text-xs text-violet-100/80 sm:text-sm">Koperasi Eksisting Kabupaten Tangerang</p>
                </div>

                <div class="flex flex-row gap-2 sm:gap-3">
                    <a href="{{ route('portal.general.login') }}" onclick="event.stopPropagation()"
                       class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-white
                              px-5 py-2.5 text-sm font-bold text-violet-700 shadow-lg transition
                              hover:bg-violet-50 hover:shadow-violet-200/50
                              focus:outline-none focus:ring-2 focus:ring-white focus:ring-offset-2 focus:ring-offset-violet-700
                              sm:px-7 sm:py-3">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5
                                     A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15
                                     M12 9l-3 3m0 0l3 3m-3-3h12.75" />
                        </svg>
                        Masuk
                    </a>
                    <a href="{{ route('portal.general.register') }}" onclick="event.stopPropagation()"
                       class="inline-flex items-center justify-center gap-1.5 rounded-xl
                              border-2 border-white/60 bg-white/10 px-5 py-2.5 text-sm font-bold text-white
                              backdrop-blur-sm transition hover:bg-white/20
                              focus:outline-none focus:ring-2 focus:ring-white focus:ring-offset-2 focus:ring-offset-violet-700
                              sm:px-7 sm:py-3">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0
                                     3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109
                                     A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.766z" />
                        </svg>
                        Daftar
                    </a>
                </div>
            </div>
        </div>

    </div>

    @fluxScripts
</body>
</html>
