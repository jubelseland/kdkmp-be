{{-- Kartu piutang anggota: saldo berjalan dari belanja kredit, pembayaran, retur, dan hapus buku. --}}
@php
    $rupiah = fn ($amount): string => 'Rp '.number_format((float) $amount, 0, ',', '.');
    $summary = $this->summary();
    $ledger = $this->ledger();
@endphp
<x-filament-panels::page>
    <div class="grid gap-4 sm:grid-cols-4">
        @foreach ([
            'Limit' => $rupiah($summary['limit']),
            'Terpakai' => $rupiah($summary['used']),
            'Sisa limit' => $rupiah($summary['available']),
            'Status kredit' => $summary['eligible'] ? 'Boleh belanja kredit' : $summary['reason'],
        ] as $label => $value)
            <x-filament::section compact>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                <p class="mt-1 text-lg font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section>
        <x-slot name="heading">Riwayat</x-slot>
        <x-slot name="description">{{ $member->member_number }} · tagihan tertua dilunasi dulu</x-slot>

        @if ($ledger->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada belanja kredit.</p>
        @else
            <div class="-mx-6 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-gray-500 dark:text-gray-400">
                        <tr class="border-b border-gray-950/5 dark:border-white/10">
                            <th class="px-6 py-2 font-medium">Tanggal</th>
                            <th class="px-3 py-2 font-medium">Jenis</th>
                            <th class="px-3 py-2 font-medium">Keterangan</th>
                            <th class="px-3 py-2 text-right font-medium">Debit</th>
                            <th class="px-3 py-2 text-right font-medium">Kredit</th>
                            <th class="px-6 py-2 text-right font-medium">Saldo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-950/5 dark:divide-white/10">
                        @foreach ($ledger as $row)
                            <tr>
                                <td class="whitespace-nowrap px-6 py-2">{{ $row['date']->format('d/m/Y H:i') }}</td>
                                <td class="px-3 py-2">{{ $row['type'] }}</td>
                                <td class="px-3 py-2 text-gray-600 dark:text-gray-300">{{ $row['description'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right">{{ $row['debit'] > 0 ? $rupiah($row['debit']) : '' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right">{{ $row['credit'] > 0 ? $rupiah($row['credit']) : '' }}</td>
                                <td class="whitespace-nowrap px-6 py-2 text-right font-medium">{{ $rupiah($row['balance']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
