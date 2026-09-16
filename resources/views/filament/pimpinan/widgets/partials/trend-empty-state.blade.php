@props([
    'heading' => 'Tren vs triwulan sebelumnya',
    'message',
])

<x-filament::section>
    <x-slot name="heading">
        {{ $heading }}
    </x-slot>

    <div class="flex flex-col items-center justify-center px-4 py-10 text-center">
        <div class="mb-3 rounded-full bg-gray-100 p-3 dark:bg-white/10">
            <x-filament::icon
                icon="heroicon-o-presentation-chart-line"
                class="h-8 w-8 text-gray-400 dark:text-gray-500"
            />
        </div>

        <p class="text-base font-semibold text-gray-950 dark:text-white">
            Belum bisa dibandingkan
        </p>
        <p class="mt-1 max-w-lg text-sm text-gray-500 dark:text-gray-400">
            {{ $message }}
        </p>
    </div>
</x-filament::section>
