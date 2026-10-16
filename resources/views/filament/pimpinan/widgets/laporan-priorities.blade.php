<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Antrian prioritas
        </x-slot>

        <x-slot name="description">
            KDKMP yang masuk Prioritas atau Perlu Pembinaan. Klik baris untuk melihat penilaian 6 indikator kinerja; klik header kolom untuk mengurutkan.
        </x-slot>

        @php
            $tableRows = collect($priorities)
                ->values()
                ->map(function (array $row): array {
                    $classification = (string) ($row['classification'] ?? '-');

                    return [
                        'id' => (int) ($row['id'] ?? 0),
                        'name' => (string) ($row['name'] ?? '-'),
                        'district' => (string) ($row['district'] ?? '-'),
                        'classification' => $classification,
                        'classification_rank' => match ($classification) {
                            'Prioritas' => 0,
                            'Perlu Pembinaan' => 1,
                            default => 2,
                        },
                        'classification_color' => match ($classification) {
                            'Prioritas' => 'danger',
                            'Perlu Pembinaan' => 'warning',
                            default => 'gray',
                        },
                        'reasons' => implode(' · ', array_slice($row['reasons'] ?? [], 0, 2)),
                    ];
                })
                ->all();
        @endphp

        @if ($tableRows === [])
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Tidak ada KDKMP prioritas/perlu pembinaan pada filter ini.
            </p>
        @else
            <div
                x-data="{
                    sortKey: 'classification_rank',
                    sortDir: 'asc',
                    rows: {{ \Illuminate\Support\Js::from($tableRows) }},
                    sortBy(key) {
                        if (this.sortKey === key) {
                            this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                            return;
                        }

                        this.sortKey = key;
                        this.sortDir = 'asc';
                    },
                    sortedRows() {
                        return [...this.rows].sort((a, b) => {
                            const av = a[this.sortKey];
                            const bv = b[this.sortKey];

                            if (typeof av === 'number' && typeof bv === 'number') {
                                return this.sortDir === 'asc' ? av - bv : bv - av;
                            }

                            return this.sortDir === 'asc'
                                ? String(av ?? '').localeCompare(String(bv ?? ''), 'id')
                                : String(bv ?? '').localeCompare(String(av ?? ''), 'id');
                        });
                    },
                    isSorted(key) {
                        return this.sortKey === key;
                    },
                    isAsc(key) {
                        return this.sortKey === key && this.sortDir === 'asc';
                    },
                }"
                class="fi-ta-ctn max-h-96 overflow-auto"
            >
                <table class="fi-ta-table min-w-[48rem]">
                    <thead class="sticky top-0 z-20 bg-gray-50 dark:bg-white/5">
                        <tr>
                            @foreach ([
                                ['key' => 'name', 'label' => 'Nama KDKMP', 'align' => 'start', 'sticky' => true],
                                ['key' => 'district', 'label' => 'Kecamatan', 'align' => 'start', 'sticky' => false],
                                ['key' => 'classification_rank', 'label' => 'Klasifikasi', 'align' => 'start', 'sticky' => false],
                                ['key' => 'reasons', 'label' => 'Alasan utama', 'align' => 'start', 'sticky' => false],
                            ] as $column)
                                <th
                                    @class([
                                        'fi-ta-header-cell',
                                        'fi-align-'.$column['align'],
                                        'bg-gray-50 dark:bg-white/5',
                                        'sticky left-0 z-30' => $column['sticky'],
                                    ])
                                    :class="{ 'fi-ta-header-cell-sorted': isSorted('{{ $column['key'] }}') }"
                                >
                                    <button
                                        type="button"
                                        class="fi-ta-header-cell-sort-btn"
                                        @click="sortBy('{{ $column['key'] }}')"
                                    >
                                        <span>{{ $column['label'] }}</span>

                                        <x-filament::icon
                                            icon="heroicon-m-chevron-up"
                                            class="fi-icon h-4 w-4"
                                            x-cloak
                                            x-show="isAsc('{{ $column['key'] }}')"
                                        />
                                        <x-filament::icon
                                            icon="heroicon-m-chevron-down"
                                            class="fi-icon h-4 w-4"
                                            x-cloak
                                            x-show="! isAsc('{{ $column['key'] }}')"
                                        />
                                    </button>
                                </th>
                            @endforeach
                            <th class="fi-ta-header-cell fi-align-end bg-gray-50 dark:bg-white/5">
                                <span class="sr-only">Aksi</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="row in sortedRows()" :key="row.id">
                            <tr
                                class="fi-ta-row fi-clickable group cursor-pointer"
                                role="button"
                                tabindex="0"
                                @click="$wire.mountAction('viewAssessment', { cooperative: row.id })"
                                @keydown.enter="$wire.mountAction('viewAssessment', { cooperative: row.id })"
                            >
                                <td class="fi-ta-cell sticky left-0 z-10 bg-white group-hover:bg-gray-50 dark:bg-gray-900 dark:group-hover:bg-white/5">
                                    <div class="px-3 py-4 text-sm font-medium text-primary-600 group-hover:underline sm:ps-6 dark:text-primary-400" x-text="row.name"></div>
                                </td>
                                <td class="fi-ta-cell">
                                    <div class="px-3 py-4 text-sm text-gray-700 dark:text-gray-200" x-text="row.district"></div>
                                </td>
                                <td class="fi-ta-cell">
                                    <div class="px-3 py-4">
                                        <x-filament::badge
                                            color="danger"
                                            size="sm"
                                            x-show="row.classification_color === 'danger'"
                                            x-cloak
                                        >
                                            <span x-text="row.classification"></span>
                                        </x-filament::badge>
                                        <x-filament::badge
                                            color="warning"
                                            size="sm"
                                            x-show="row.classification_color === 'warning'"
                                            x-cloak
                                        >
                                            <span x-text="row.classification"></span>
                                        </x-filament::badge>
                                        <x-filament::badge
                                            color="gray"
                                            size="sm"
                                            x-show="row.classification_color === 'gray'"
                                            x-cloak
                                        >
                                            <span x-text="row.classification"></span>
                                        </x-filament::badge>
                                    </div>
                                </td>
                                <td class="fi-ta-cell">
                                    <div
                                        class="px-3 py-4 text-sm text-gray-600 sm:pe-6 dark:text-gray-400"
                                        x-text="row.reasons || '-'"
                                    ></div>
                                </td>
                                <td class="fi-ta-cell">
                                    <div class="flex justify-end px-3 py-4 sm:pe-6">
                                        <x-filament::link
                                            tag="button"
                                            icon="heroicon-m-chart-bar"
                                            size="sm"
                                            @click.stop="$wire.mountAction('viewAssessment', { cooperative: row.id })"
                                        >
                                            Lihat penilaian
                                        </x-filament::link>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
