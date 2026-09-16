@php
    $showDistrictLinks ??= false;

    $tableRows = collect($rows)
        ->values()
        ->map(fn (array $row): array => [
            'district' => (string) ($row['district'] ?? '-'),
            'total' => (int) ($row['total'] ?? 0),
            'prioritas' => (int) ($row['prioritas'] ?? 0),
            'perlu_pembinaan' => (int) ($row['perlu_pembinaan'] ?? 0),
            'cukup' => (int) ($row['cukup'] ?? 0),
            'baik' => (int) ($row['baik'] ?? 0),
            'url' => $row['url'] ?? null,
        ])
        ->all();
@endphp

@if ($tableRows === [])
    <p class="text-sm text-gray-500 dark:text-gray-400">
        Belum ada data kecamatan.
    </p>
@else
    <div
        x-data="{
            sortKey: 'prioritas',
            sortDir: 'desc',
            rows: {{ \Illuminate\Support\Js::from($tableRows) }},
            sortBy(key) {
                if (this.sortKey === key) {
                    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
                    return;
                }

                this.sortKey = key;
                this.sortDir = key === 'district' ? 'asc' : 'desc';
            },
            sortedRows() {
                return [...this.rows].sort((a, b) => {
                    const av = a[this.sortKey];
                    const bv = b[this.sortKey];

                    if (typeof av === 'string') {
                        return this.sortDir === 'asc'
                            ? av.localeCompare(bv, 'id')
                            : bv.localeCompare(av, 'id');
                    }

                    return this.sortDir === 'asc' ? av - bv : bv - av;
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
        <table class="fi-ta-table min-w-[40rem]">
            <thead class="sticky top-0 z-20 bg-gray-50 dark:bg-white/5">
                <tr>
                    @foreach ([
                        ['key' => 'district', 'label' => 'Kecamatan', 'align' => 'start', 'sticky' => true],
                        ['key' => 'total', 'label' => 'Total', 'align' => 'end', 'sticky' => false],
                        ['key' => 'prioritas', 'label' => 'Prioritas', 'align' => 'end', 'sticky' => false],
                        ['key' => 'perlu_pembinaan', 'label' => 'Perlu Pembinaan', 'align' => 'end', 'sticky' => false],
                        ['key' => 'cukup', 'label' => 'Cukup', 'align' => 'end', 'sticky' => false],
                        ['key' => 'baik', 'label' => 'Baik', 'align' => 'end', 'sticky' => false],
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
                </tr>
            </thead>
            <tbody>
                <template x-for="row in sortedRows()" :key="row.district">
                    <tr class="fi-ta-row fi-clickable group">
                        <td class="fi-ta-cell sticky left-0 z-10 bg-white group-hover:bg-gray-50 dark:bg-gray-900 dark:group-hover:bg-white/5">
                            <div class="px-3 py-4 text-sm sm:ps-6">
                                @if ($showDistrictLinks)
                                    <a
                                        x-show="row.url"
                                        :href="row.url"
                                        class="font-medium text-primary-600 hover:underline dark:text-primary-400"
                                        x-text="row.district"
                                    ></a>
                                    <span
                                        x-show="! row.url"
                                        class="font-medium text-gray-950 dark:text-white"
                                        x-text="row.district"
                                    ></span>
                                @else
                                    <span class="font-medium text-gray-950 dark:text-white" x-text="row.district"></span>
                                @endif
                            </div>
                        </td>
                        <td class="fi-ta-cell">
                            <div
                                class="px-3 py-4 text-end text-sm tabular-nums"
                                :class="row.total > 0 ? 'font-medium text-gray-950 dark:text-white' : 'text-gray-400 dark:text-gray-500'"
                                x-text="new Intl.NumberFormat('id-ID').format(row.total)"
                            ></div>
                        </td>
                        <td class="fi-ta-cell">
                            <div class="flex justify-end px-3 py-4">
                                <x-filament::badge
                                    color="danger"
                                    size="sm"
                                    x-show="row.prioritas > 0"
                                    x-cloak
                                >
                                    <span x-text="new Intl.NumberFormat('id-ID').format(row.prioritas)"></span>
                                </x-filament::badge>
                                <span
                                    x-show="row.prioritas === 0"
                                    class="text-sm tabular-nums text-gray-400 dark:text-gray-500"
                                >0</span>
                            </div>
                        </td>
                        <td class="fi-ta-cell">
                            <div class="flex justify-end px-3 py-4">
                                <x-filament::badge
                                    color="warning"
                                    size="sm"
                                    x-show="row.perlu_pembinaan > 0"
                                    x-cloak
                                >
                                    <span x-text="new Intl.NumberFormat('id-ID').format(row.perlu_pembinaan)"></span>
                                </x-filament::badge>
                                <span
                                    x-show="row.perlu_pembinaan === 0"
                                    class="text-sm tabular-nums text-gray-400 dark:text-gray-500"
                                >0</span>
                            </div>
                        </td>
                        <td class="fi-ta-cell">
                            <div
                                class="px-3 py-4 text-end text-sm tabular-nums"
                                :class="row.cukup > 0 ? 'font-medium text-info-600 dark:text-info-400' : 'text-gray-400 dark:text-gray-500'"
                                x-text="new Intl.NumberFormat('id-ID').format(row.cukup)"
                            ></div>
                        </td>
                        <td class="fi-ta-cell">
                            <div
                                class="px-3 py-4 text-end text-sm tabular-nums sm:pe-6"
                                :class="row.baik > 0 ? 'font-medium text-success-600 dark:text-success-400' : 'text-gray-400 dark:text-gray-500'"
                                x-text="new Intl.NumberFormat('id-ID').format(row.baik)"
                            ></div>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
@endif
