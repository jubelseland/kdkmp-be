@if (! $cooperative)
    <p class="text-sm text-gray-500 dark:text-gray-400">KDKMP tidak ditemukan.</p>
@else
    <div class="space-y-6">
        <div class="space-y-2">
            <div class="flex flex-wrap items-center gap-2">
                @if ($classification)
                    <x-filament::badge :color="$classification === 'Prioritas' ? 'danger' : 'warning'">
                        {{ $classification }}
                    </x-filament::badge>
                @endif
                <span class="text-sm text-gray-500 dark:text-gray-400">
                    {{ $cooperative->village?->district?->name ?? 'Kecamatan belum dipetakan' }}
                    · {{ $periodLabel ?? 'Semua periode (penilaian terbaru)' }}
                </span>
            </div>

            @if ($reasons !== [])
                <ul class="list-disc space-y-1 pl-5 text-sm text-gray-700 dark:text-gray-300">
                    @foreach ($reasons as $reason)
                        <li>{{ $reason }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div>
            <p class="text-sm font-semibold text-gray-950 dark:text-white">Penilaian 6 indikator kinerja</p>

            @if ($assessment === null)
                <p class="mt-2 rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-500 dark:border-white/10 dark:text-gray-400">
                    Belum ada penilaian kinerja{{ $periodLabel ? ' untuk '.$periodLabel : '' }}.
                </p>
            @else
                <div class="mt-2 flex flex-wrap items-center gap-3 rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                    <span class="text-2xl font-bold text-gray-950 dark:text-white">
                        {{ number_format($assessment['score'], 1, ',', '.') }}%
                    </span>
                    <x-filament::badge :color="$assessment['category']->color()">
                        {{ $assessment['category']->label() }}
                    </x-filament::badge>
                    <span class="text-xs text-gray-500 dark:text-gray-400">
                        Skor gabungan · {{ $assessment['period_label'] }}
                        @if ($assessment['assessed_at'])
                            · dinilai {{ $assessment['assessed_at'] }}
                        @endif
                        @if ($assessment['assessed_by'])
                            oleh {{ $assessment['assessed_by'] }}
                        @endif
                    </span>
                </div>

                <table class="mt-3 w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-white/10 dark:text-gray-400">
                            <th class="py-2 pe-3 font-medium">Indikator</th>
                            <th class="px-2 py-2 text-end font-medium">Rasio</th>
                            <th class="px-2 py-2 text-center font-medium">Kredit</th>
                            <th class="py-2 ps-2 font-medium">Kategori</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($assessment['indicators'] as $row)
                            <tr class="border-b border-gray-100 last:border-0 dark:border-white/5">
                                <td class="py-2 pe-3 text-gray-950 dark:text-white">{{ $row['label'] }}</td>
                                <td class="px-2 py-2 text-end tabular-nums text-gray-700 dark:text-gray-300">
                                    {{ $row['ratio_percent'] === null ? '-' : number_format($row['ratio_percent'], 2, ',', '.').'%' }}
                                </td>
                                <td class="px-2 py-2 text-center tabular-nums text-gray-700 dark:text-gray-300">{{ $row['credit'] }}</td>
                                <td class="py-2 ps-2">
                                    <x-filament::badge :color="$row['category']->color()" size="sm">
                                        {{ $row['category']->label() }}
                                    </x-filament::badge>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if ($links !== [])
            <div class="flex flex-wrap gap-3 border-t border-gray-200 pt-4 dark:border-white/10">
                @foreach ($links as $label => $url)
                    <x-filament::link :href="$url" icon="heroicon-m-arrow-top-right-on-square">
                        {{ $label }}
                    </x-filament::link>
                @endforeach
            </div>
        @endif
    </div>
@endif
