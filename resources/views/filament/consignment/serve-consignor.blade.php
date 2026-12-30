{{-- Satu penitip dari atas ke bawah: hitung sisa, bayar, titip lagi. Tulisan dan tombolnya sengaja besar. --}}
<x-filament-panels::page>
    <x-filament::section>
        <ol class="-my-5 divide-y divide-gray-200 text-sm text-gray-950 dark:divide-white/10 dark:text-white">
            @include('filament.consignment.serve.count')
            @includeWhen($canReturn && $returns->isNotEmpty(), 'filament.consignment.serve.returns')
            @include('filament.consignment.serve.payment')
            @include('filament.consignment.serve.delivery')
        </ol>
    </x-filament::section>
</x-filament-panels::page>
