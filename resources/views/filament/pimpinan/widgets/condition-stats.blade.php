<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Pemetaan 4 warna
        </x-slot>

        <x-slot name="description">
            Pembagian kondisi KDKMP berdasarkan pemakaian sistem, penilaian kinerja, tindak lanjut, dan kelengkapan dokumen. Klik kartu untuk membuka daftarnya.
        </x-slot>

        <div class="grid grid-cols-1 items-stretch gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
            @foreach ($cards as $card)
                <a
                    href="{{ $card['url'] }}"
                    class="group flex h-full min-h-44 flex-col overflow-hidden rounded-xl border {{ $card['tone']['border'] }} {{ $card['tone']['bg'] }} p-4 transition hover:brightness-[0.98] dark:hover:brightness-110"
                >
                    <div class="flex min-h-14 flex-col gap-1">
                        <p class="text-sm leading-snug font-medium text-gray-600 dark:text-gray-300">
                            {{ $card['label'] }}
                        </p>
                        <span class="text-xs font-semibold {{ $card['tone']['badge'] }}">
                            {{ $card['meaning'] }}
                        </span>
                    </div>

                    <div class="mt-auto pt-3">
                        <div class="flex items-center gap-2">
                            <x-filament::icon
                                :icon="$card['icon']"
                                class="h-6 w-6 shrink-0 {{ $card['tone']['icon'] }}"
                            />
                            <p class="text-3xl font-bold tracking-tight {{ $card['tone']['value'] }}">
                                {{ number_format($card['count'], 0, ',', '.') }}
                            </p>
                        </div>

                        <div class="mt-3 h-2 w-full shrink-0 overflow-hidden rounded-full bg-black/10 dark:bg-white/15">
                            <div @class([
                                'h-full w-full rounded-full',
                                $card['tone']['bar'],
                            ])></div>
                        </div>

                        <p class="mt-2 min-h-8 text-xs leading-snug text-gray-500 dark:text-gray-400">
                            KDKMP dalam klasifikasi ini
                        </p>
                    </div>
                </a>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
