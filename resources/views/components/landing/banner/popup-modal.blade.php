@php
$popupBanners = [
    asset('assets/images/img-banner-btn-1.webp'),
    asset('assets/images/img-banner-btn-2.webp'),
    asset('assets/images/img-banner-btn-3.jpg'),
];
@endphp

<div
    x-data="{ open: false, current: 0, total: {{ count($popupBanners) }} }"
    x-init="setTimeout(() => { open = true }, 500); setInterval(() => { if (open) current = (current + 1) % total }, 3500)"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[70] flex items-center justify-center p-4 sm:p-6">
    <div class="absolute inset-0 bg-black/60 backdrop-blur-[1px]" @click="open = false"></div>

    <div class="relative w-full max-w-5xl">
        <button
            type="button"
            @click="open = false"
            class="absolute -top-3 -right-3 z-20 inline-flex h-9 w-9 items-center justify-center rounded-full bg-white text-zinc-700 shadow-lg transition hover:bg-zinc-100"
            aria-label="Tutup popup promo">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>

        <div class="relative overflow-hidden rounded-2xl bg-white shadow-2xl ring-1 ring-black/10">
            <div class="flex transition-transform duration-700 ease-in-out" :style="`transform: translateX(-${current * 100}%)`">
                @foreach ($popupBanners as $banner)
                    <div class="w-full shrink-0">
                        <img
                            src="{{ $banner }}"
                            alt="Banner promosi"
                            class="h-auto w-full object-cover"
                            loading="lazy">
                    </div>
                @endforeach
            </div>

            <div class="absolute inset-x-0 bottom-3 flex justify-center gap-2">
                @foreach ($popupBanners as $index => $banner)
                    <button
                        type="button"
                        x-on:click="current = {{ $index }}"
                        class="h-2.5 rounded-full transition-all"
                        :class="current === {{ $index }} ? 'w-8 bg-white' : 'w-2.5 bg-white/60 hover:bg-white/80'"
                        aria-label="Pindah ke banner {{ $index + 1 }}">
                    </button>
                @endforeach
            </div>
        </div>
    </div>
</div>
