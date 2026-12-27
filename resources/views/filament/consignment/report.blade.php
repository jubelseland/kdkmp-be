@php
    use App\Filament\Support\ConsignmentScreen;
    use App\Support\ConsignmentQuantity;
@endphp

<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-2">
        <x-filament::section heading="Mendekati kedaluwarsa" compact>
            @if ($nearExpiry->isEmpty())
                <p class="text-sm text-gray-600 dark:text-gray-400">Tidak ada barang yang perlu diperhatikan.</p>
            @else
                <ul class="max-h-64 divide-y divide-gray-200 overflow-y-auto text-sm dark:divide-white/10">
                    @foreach ($nearExpiry as $row)
                        <li class="flex justify-between gap-4 py-2">
                            <span>
                                <span class="font-medium text-gray-950 dark:text-white">{{ $row['product']->name }}</span>
                                <span class="block text-gray-500 dark:text-gray-400">
                                    {{ $row['product']->consignor?->full_name }} · {{ ConsignmentQuantity::format($row['product'], $row['quantity']) }}
                                </span>
                            </span>
                            <span @class(['text-right', 'text-danger-600 dark:text-danger-400' => $row['days_left'] < 0, 'text-warning-600 dark:text-warning-400' => $row['days_left'] >= 0])>
                                {{ $row['expires_on']->translatedFormat('d M Y') }}
                                <span class="block">
                                    {{ match (true) { $row['days_left'] < 0 => 'Sudah lewat', $row['days_left'] === 0 => 'Hari ini', default => $row['days_left'].' hari lagi' } }}
                                </span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-filament::section>

        <x-filament::section heading="Kecocokan dengan pembukuan" compact>
            <dl class="space-y-1 text-sm">
                @foreach (['Utang konsinyasi (akun 2107)' => 'ledger', 'Hak penitip yang belum dibayar' => 'unpaid', 'Selisih' => 'difference'] as $label => $key)
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="font-medium tabular-nums">{{ ConsignmentScreen::money($reconciliation[$key]) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p @class(['mt-3 text-sm', 'text-success-600 dark:text-success-400' => $reconciliation['difference'] == 0.0, 'text-danger-600 dark:text-danger-400' => $reconciliation['difference'] != 0.0])>
                {{ $reconciliation['difference'] == 0.0 ? 'Cocok.' : 'Belum cocok. Periksa jurnal titipan yang diubah atau dibuat manual, dan catatan jurnal yang gagal.' }}
                @if ($reconciliation['draft'] != 0.0)
                    Termasuk {{ ConsignmentScreen::money($reconciliation['draft']) }} dari jurnal yang belum diposting.
                @endif
            </p>
        </x-filament::section>
    </div>

    <x-filament::tabs>
        @foreach ($this::REPORTS as $key => $label)
            <x-filament::tabs.item :active="$report === $key" wire:click="showReport('{{ $key }}')">{{ $label }}</x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    {{ $this->table }}
</x-filament-panels::page>
