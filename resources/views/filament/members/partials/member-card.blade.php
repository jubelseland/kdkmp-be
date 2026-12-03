{{--
    Kartu tanda anggota: tampak depan berwarna dan tampak belakang berisi kode QR, dibalik dengan
    animasi 3D. Variabel dari MemberProfile: $member, $cooperativeName, $cooperativeLegalNumber, $cooperativeLogoUrl, $qrSvg.
--}}
@php
    // Pola titik halus di tampak depan.
    $dots = 'background-image: radial-gradient(rgb(255 255 255 / 0.14) 1.5px, transparent 1.5px); background-size: 14px 14px;';
    $faceStyle = '-webkit-backface-visibility: hidden; backface-visibility: hidden;';

    // Potongan kartu berupa lubang sungguhan (CSS mask), jadi lapisan kartu di belakangnya terlihat.
    // Posisi di tampak belakang dicerminkan dari tampak depan, seperti kartu fisik yang dibalik.
    $notch = fn (string $x): string => "-webkit-mask-image: radial-gradient(ellipse 2.6rem 1.1rem at {$x} 100%, transparent 98%, #000 100%); mask-image: radial-gradient(ellipse 2.6rem 1.1rem at {$x} 100%, transparent 98%, #000 100%);";
@endphp

<div x-data="{ flipped: false }" class="rounded-2xl bg-gray-100 px-4 py-6 dark:bg-white/5">
    <div class="relative mx-auto h-[28rem] w-full max-w-[16rem]" style="perspective: 1200px;">
        {{-- Lapisan kartu di belakang, kesan tumpukan kartu --}}
        <div class="absolute inset-y-3 -right-4 left-6 rounded-3xl bg-primary-300 dark:bg-primary-800"></div>
        <div class="absolute inset-y-1.5 -right-2 left-3 rounded-3xl bg-primary-400 dark:bg-primary-700"></div>

        <div class="relative h-full w-full transition-transform duration-700"
             style="transform-style: preserve-3d;"
             x-bind:style="{ transform: flipped ? 'rotateY(180deg)' : 'rotateY(0deg)' }">

            {{-- Tampak depan --}}
            <div class="absolute inset-0 flex flex-col overflow-hidden rounded-3xl bg-gradient-to-br from-primary-500 via-primary-600 to-primary-800 px-5 pt-5 pb-12 text-white"
                 style="{{ $faceStyle }} {{ $notch('34%') }}">
                <div class="pointer-events-none absolute inset-0" style="{{ $dots }}"></div>
                <div class="pointer-events-none absolute -right-20 top-24 h-56 w-56 rotate-45 rounded-[3rem] bg-white/10"></div>

                <div class="relative flex items-start justify-between">
                    <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-white p-2 shadow-sm">
                        <img src="{{ $cooperativeLogoUrl }}" alt="Logo koperasi" class="max-h-full max-w-full object-contain" />
                    </div>
                    <x-filament::icon icon="heroicon-o-identification" class="h-7 w-7 text-white/80" />
                </div>

                <div class="relative mt-6">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-white/70">Kartu Anggota</p>
                    <p class="mt-1 text-sm font-semibold uppercase leading-snug">{{ $cooperativeName }}</p>
                </div>

                <div class="relative mt-auto">
                    <p class="text-lg font-bold uppercase leading-tight">{{ $member->full_name }}</p>
                    <p class="mt-1 font-mono text-sm tracking-wider text-white/85">{{ $member->member_number ?: 'Belum ada nomor' }}</p>

                    <div class="mt-5 flex items-end justify-between gap-3">
                        <div>
                            <p class="text-xs text-white/70">anggota sejak</p>
                            <p class="text-2xl font-bold leading-none">{{ $member->join_date?->format('m/y') ?? '--/--' }}</p>
                        </div>
                        <span role="button" tabindex="0"
                              x-on:click="flipped = true" x-on:keydown.enter="flipped = true"
                              class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-white px-3.5 py-1.5 text-xs font-semibold text-gray-900 shadow-sm transition hover:bg-white/90">
                            <x-filament::icon icon="heroicon-m-qr-code" class="h-4 w-4" />
                            Kode QR
                        </span>
                    </div>
                </div>
            </div>

            {{-- Tampak belakang: kode QR --}}
            <div class="absolute inset-0 flex flex-col items-center overflow-hidden rounded-3xl bg-white px-5 pt-5 pb-12 text-center text-gray-950"
                 style="{{ $faceStyle }} {{ $notch('66%') }} transform: rotateY(180deg);">
                <div class="flex w-full items-center gap-2 text-left">
                    <img src="{{ $cooperativeLogoUrl }}" alt="Logo koperasi" class="h-9 w-9 shrink-0 object-contain" />
                    <div class="min-w-0">
                        <p class="truncate text-[11px] font-bold uppercase text-primary-600">{{ $cooperativeName }}</p>
                        @if (filled($cooperativeLegalNumber))
                            <p class="truncate text-[10px] text-gray-500">{{ $cooperativeLegalNumber }}</p>
                        @endif
                    </div>
                </div>

                <div class="mt-3 flex aspect-square w-full items-center justify-center rounded-xl bg-white p-3 ring-1 ring-gray-950/10">
                    @if ($qrSvg)
                        <div class="h-full w-full [&>svg]:h-full [&>svg]:w-full">{!! $qrSvg !!}</div>
                    @else
                        <p class="px-4 text-xs text-gray-500">Kode QR tersedia setelah anggota memiliki nomor anggota.</p>
                    @endif
                </div>

                <p class="mt-4 font-bold uppercase leading-tight">{{ $member->full_name }}</p>
                <p class="mt-0.5 font-mono text-sm tracking-wider text-gray-600">{{ $member->member_number ?: '-' }}</p>
                <p class="mt-2 text-xs text-gray-500">Pindai untuk memeriksa keanggotaan</p>

                <span role="button" tabindex="0"
                      x-on:click="flipped = false" x-on:keydown.enter="flipped = false"
                      class="mt-auto inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-primary-600 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-primary-500">
                    <x-filament::icon icon="heroicon-m-arrow-uturn-left" class="h-3.5 w-3.5" />
                    Tampak Depan
                </span>
            </div>
        </div>
    </div>
</div>
