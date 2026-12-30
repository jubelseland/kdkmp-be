{{-- Satu baris per penitip; tekan barisnya untuk membuka halaman penitip itu. --}}
@php
    use App\Filament\Resources\Consignments\Suppliers\SupplierResource;
    use App\Filament\Support\ConsignmentScreen;
@endphp

<x-filament::section heading="Perlu dikerjakan hari ini">
    @if ($tasks->isEmpty())
        <p class="text-sm text-gray-600 dark:text-gray-400">Tidak ada yang perlu dikerjakan hari ini.</p>
    @else
        <ul class="-m-6 divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($tasks as $task)
                <li>
                    <a
                        {{ \Filament\Support\generate_href_html(SupplierResource::getUrl('serve', ['record' => $task['supplier']])) }}
                        class="flex items-center gap-4 px-6 py-3 transition hover:bg-gray-50 focus-visible:bg-gray-50 dark:hover:bg-white/5 dark:focus-visible:bg-white/5"
                    >
                        <span class="flex flex-1 flex-wrap items-center gap-x-4 gap-y-2">
                            <span class="min-w-40 flex-1">
                                <span class="block text-sm font-semibold text-gray-950 dark:text-white">{{ $task['supplier']->name }}</span>
                                <span class="block text-sm text-gray-600 dark:text-gray-400">{{ $task['supplier']->kindLabel() }}</span>
                            </span>
                            <span class="flex flex-wrap gap-2">
                                @if ($task['due'] > 0)
                                    <x-filament::badge color="warning">Hitung sisa {{ $task['due'] }} barang</x-filament::badge>
                                @endif
                                @if ($task['payable'] > 0)
                                    <x-filament::badge color="success">Siap dibayar {{ ConsignmentScreen::money($task['payable']) }}</x-filament::badge>
                                @endif
                                @if ($task['returns'] > 0)
                                    <x-filament::badge color="gray">Retur belum diambil</x-filament::badge>
                                @endif
                                @if ($task['closing'] > 0)
                                    <x-filament::badge color="gray">Hitung saat toko tutup</x-filament::badge>
                                @endif
                            </span>
                        </span>
                        <x-filament::icon icon="heroicon-m-chevron-right" class="size-5 shrink-0 text-gray-400" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-filament::section>
