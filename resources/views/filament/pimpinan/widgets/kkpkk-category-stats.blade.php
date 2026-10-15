<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Sebaran hasil penilaian
        </x-slot>

        <x-slot name="description">
            Jumlah KDKMP per kategori dari skor gabungan ({{ number_format($total, 0, ',', '.') }} KDKMP dinilai). Klik kartu untuk menyaring tabel di bawah.
        </x-slot>

        @if ($hasActiveCategory)
            <x-slot name="headerEnd">
                <x-filament::link tag="button" wire:click="filterByCategory(null)">
                    Tampilkan semua kategori
                </x-filament::link>
            </x-slot>
        @endif

        <div class="grid grid-cols-1 items-stretch gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
            @foreach ($cards as $card)
                <button
                    type="button"
                    wire:click="filterByCategory('{{ $card['active'] ? '' : $card['key'] }}')"
                    class="group flex h-full min-h-44 flex-col overflow-hidden rounded-xl border p-4 text-left transition hover:brightness-[0.98] dark:hover:brightness-110 {{ $card['tone']['border'] }} {{ $card['tone']['bg'] }} {{ $card['active'] ? 'ring-2 ring-inset ring-gray-900/15 dark:ring-white/25' : '' }}"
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
                            KDKMP dalam kategori ini
                        </p>
                    </div>
                </button>
            @endforeach
        </div>

        <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
            Kategori dihitung dari skor gabungan. Indikator yang Tidak Sehat tetap dihitung di pemetaan 4 warna.
        </p>
    </x-filament::section>
</x-filament-widgets::widget>
