<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">
            Sebaran kondisi per kecamatan
        </x-slot>

        <x-slot name="description">
            Klik header kolom untuk mengurutkan. Header dan nama kecamatan tetap terlihat saat digulir.
        </x-slot>

        @include('filament.pimpinan.widgets.partials.district-condition-table', [
            'rows' => $districts,
            'showDistrictLinks' => false,
        ])
    </x-filament::section>
</x-filament-widgets::widget>
