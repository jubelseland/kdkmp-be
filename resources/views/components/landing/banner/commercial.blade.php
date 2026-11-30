@php
$promoImages = [
    asset('assets/images/img-banner-btn-1.webp'),
    asset('assets/images/img-banner-btn-2.webp'),
    asset('assets/images/img-banner-btn-3.jpg'),
];
@endphp

<section class="bg-white py-10 sm:py-12">
    <div class="mx-auto max-w-7xl px-6 lg:px-8">
        <div
            x-data="{ current: 0, total: {{ count($promoImages) }} }"
            x-init="setInterval(() => { current = (current + 1) % total }, 3500)">
            <div class="relative overflow-hidden rounded-2xl shadow-lg">
                <div
                    class="flex transition-transform duration-700 ease-in-out"
                    :style="`transform: translateX(-${current * 100}%)`">
                    @foreach ($promoImages as $image)
                        <div class="w-full shrink-0">
                            <img
                                src="{{ $image }}"
                                alt="Banner promosi komersial"
                                class="h-52 w-full object-cover sm:h-64 lg:h-72"
                                loading="lazy">
                        </div>
                    @endforeach
                </div>
                <!-- Indikator di dalam gambar -->
                <div class="absolute inset-x-0 bottom-3 flex justify-center gap-2 z-10">
                    @foreach ($promoImages as $index => $image)
                        <button
                            type="button"
                            x-on:click="current = {{ $index }}"
                            class="h-2.5 rounded-full transition-all"
                            :class="current === {{ $index }} ? 'w-8 bg-white' : 'w-2.5 bg-white/70 hover:bg-white/90'"
                            aria-label="Pindah ke slide {{ $index + 1 }}">
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>
