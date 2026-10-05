<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Peringatan
        </x-slot>

        <x-slot name="description">
            Hal yang perlu ditindaklanjuti lebih dulu. Klik angka untuk membuka daftar KDKMP terkait.
        </x-slot>

        <ul class="space-y-3 text-base">
            <li class="flex items-center gap-3">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6 shrink-0 text-danger-500" />
                <a href="{{ $drilldowns['prioritas'] }}" class="text-gray-950 hover:text-primary-600 hover:underline dark:text-white dark:hover:text-primary-400">
                    <span class="text-xl font-bold">
                        {{ number_format($summary['condition_counts']['prioritas'] ?? 0, 0, ',', '.') }}
                    </span>
                    <span class="text-gray-700 dark:text-gray-300">KDKMP prioritas intervensi segera</span>
                </a>
            </li>

            <li class="flex items-center gap-3">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6 shrink-0 text-warning-500" />
                <a href="{{ $drilldowns['perlu_pembinaan'] }}" class="text-gray-950 hover:text-primary-600 hover:underline dark:text-white dark:hover:text-primary-400">
                    <span class="text-xl font-bold">
                        {{ number_format($summary['condition_counts']['perlu_pembinaan'] ?? 0, 0, ',', '.') }}
                    </span>
                    <span class="text-gray-700 dark:text-gray-300">KDKMP perlu pembinaan</span>
                </a>
            </li>

            <li class="flex items-center gap-3">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6 shrink-0 text-warning-500" />
                <a href="{{ $pembinaanUrl }}" class="text-gray-950 hover:text-primary-600 hover:underline dark:text-white dark:hover:text-primary-400">
                    <span class="text-xl font-bold">
                        {{ number_format($summary['open_follow_ups'] ?? 0, 0, ',', '.') }}
                    </span>
                    <span class="text-gray-700 dark:text-gray-300">Rekomendasi belum ditindaklanjuti</span>
                </a>
            </li>

            <li class="flex items-center gap-3">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6 shrink-0 text-danger-500" />
                <a href="{{ $drilldowns['belum_akun'] }}" class="text-gray-950 hover:text-primary-600 hover:underline dark:text-white dark:hover:text-primary-400">
                    <span class="text-xl font-bold">
                        {{ number_format($belumAkunCount, 0, ',', '.') }}
                    </span>
                    <span class="text-gray-700 dark:text-gray-300">KDKMP belum punya akun pengurus/pengawas di SIMERAHPUTIH</span>
                </a>
            </li>

            @if (($summary['period'] ?? null) && $drilldowns['monitoring_belum'])
                <li class="flex items-center gap-3">
                    <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6 shrink-0 text-warning-500" />
                    <a href="{{ $drilldowns['monitoring_belum'] }}" class="text-gray-950 hover:text-primary-600 hover:underline dark:text-white dark:hover:text-primary-400">
                        <span class="text-xl font-bold">
                            {{ number_format($summary['monitoring_not_reported'], 0, ',', '.') }}
                        </span>
                        <span class="text-gray-700 dark:text-gray-300">
                            KDKMP belum dimonitor pada {{ $summary['period']['label'] }}
                        </span>
                    </a>
                </li>
            @endif
        </ul>

        @unless ($summary['period'] ?? null)
            <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
                Tip: pilih triwulan di filter untuk melihat monitoring per periode.
            </p>
        @endunless
    </x-filament::section>
</x-filament-widgets::widget>
