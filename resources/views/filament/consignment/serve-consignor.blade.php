{{-- Satu penitip dari atas ke bawah: penitipan barang, hitung sisa barang, pembayaran. --}}
<x-filament-panels::page>
    <x-filament::section>
        <ol class="-my-5 divide-y divide-gray-200 text-sm text-gray-950 dark:divide-white/10 dark:text-white">
            @include('filament.consignment.serve.delivery')
            @include('filament.consignment.serve.count')
            @includeWhen($canReturn && $returns->isNotEmpty(), 'filament.consignment.serve.returns')
            @include('filament.consignment.serve.payment')
        </ol>
    </x-filament::section>
</x-filament-panels::page>
