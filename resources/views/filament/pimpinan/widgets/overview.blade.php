<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Sebaran kondisi per kecamatan
        </x-slot>

        <x-slot name="description">
            @if (($districtConditionRows->first()['data_mode'] ?? 'live') === 'snapshot')
                Angka terkunci untuk periode terpilih.
            @else
                Angka mengikuti data terkini.
            @endif
            Unduh Excel lewat tombol Ekspor di bagian atas halaman. Klik header kolom untuk mengurutkan.
        </x-slot>

        <x-slot name="headerEnd">
            <x-filament::link :href="$cooperativeIndexUrl">
                Lihat semua KDKMP
            </x-filament::link>
        </x-slot>

        @if ($districtConditionRows->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Belum ada KDKMP yang dipetakan ke kecamatan.
            </p>
        @else
            @include('filament.pimpinan.widgets.partials.district-condition-table', [
                'rows' => $districtConditionRows,
                'showDistrictLinks' => true,
            ])
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
