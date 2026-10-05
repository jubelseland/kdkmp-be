<x-filament-widgets::widget>
    @if (! $available)
        @include('filament.pimpinan.widgets.partials.trend-empty-state', [
            'heading' => 'Tren vs triwulan sebelumnya',
            'message' => $emptyMessage,
        ])
    @else
        <x-filament::section>
            <x-slot name="heading">
                Tren vs triwulan sebelumnya
            </x-slot>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($metrics as $metric)
                    @php
                        $tone = match ($metric['direction'] ?? 'flat') {
                            'up' => 'text-success-600 dark:text-success-400',
                            'down' => 'text-danger-600 dark:text-danger-400',
                            default => 'text-gray-500 dark:text-gray-400',
                        };
                        $label = match ($metric['direction'] ?? 'flat') {
                            'up' => 'Naik',
                            'down' => 'Turun',
                            default => 'Stabil',
                        };
                    @endphp

                    <div class="rounded-xl border border-gray-100 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $metric['label'] }}</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-950 dark:text-white">
                            {{ number_format((float) $metric['current'], 0, ',', '.') }}
                        </p>
                        <p class="mt-2 text-sm {{ $tone }}">{{ $label }}</p>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif
</x-filament-widgets::widget>
