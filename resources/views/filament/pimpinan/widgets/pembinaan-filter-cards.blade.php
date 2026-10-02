<x-filament-widgets::widget>
    <x-filament::section class="mb-6">
        <x-slot name="heading">
            Status tindak lanjut
        </x-slot>

        <x-slot name="description">
            Klik kartu untuk memfilter daftar rekomendasi di bawah.
        </x-slot>

        <div class="grid grid-cols-1 items-stretch gap-3 sm:grid-cols-2 sm:gap-4 md:grid-cols-3 xl:grid-cols-5">
            @foreach ($statusCards as $card)
                <button
                    type="button"
                    @if ($card['action'] === 'resetFindingFilters')
                        wire:click="resetFindingFilters"
                    @else
                        wire:click="filterByDisplayStatus('{{ $card['key'] }}')"
                    @endif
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
                            {{ $card['footer'] }}
                        </p>
                    </div>
                </button>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">
            Temuan per aspek KKPKK
        </x-slot>

        <div class="grid grid-cols-1 items-stretch gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($summary['by_aspect'] as $aspectKey => $aspect)
                <button
                    type="button"
                    wire:click="filterByAspect('{{ $aspectKey }}')"
                    class="flex h-full min-h-20 flex-col rounded-lg border p-3 text-left transition hover:border-primary-400 hover:bg-gray-50 dark:hover:bg-white/5 {{ $activeAspect === $aspectKey ? 'border-primary-400 ring-1 ring-inset ring-primary-400' : 'border-gray-100 dark:border-white/5' }}"
                >
                    <p class="text-sm leading-snug text-gray-500 dark:text-gray-400">{{ $aspect['label'] }}</p>
                    <p class="mt-auto pt-2 text-xl font-semibold text-gray-950 dark:text-white">
                        {{ number_format($aspect['count'], 0, ',', '.') }}
                    </p>
                </button>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
