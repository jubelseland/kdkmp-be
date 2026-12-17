{{-- Daftar tagihan terbuka anggota, tertua di atas (urutan pelunasan). --}}
@php $rupiah = fn ($amount): string => 'Rp '.number_format((float) $amount, 0, ',', '.'); @endphp
<div class="space-y-2">
    <p class="text-sm font-medium text-gray-950 dark:text-white">Tagihan terbuka (tertua dilunasi dulu)</p>
    @if ($receivables->isEmpty())
        <p class="text-sm text-gray-500 dark:text-gray-400">Anggota ini tidak punya tagihan terbuka.</p>
    @else
        <div class="overflow-hidden rounded-lg ring-1 ring-gray-950/5 dark:ring-white/10">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-500 dark:bg-white/5 dark:text-gray-400">
                    <tr>
                        <th class="px-3 py-2 font-medium">Transaksi</th>
                        <th class="px-3 py-2 font-medium">Jatuh tempo</th>
                        <th class="px-3 py-2 text-right font-medium">Sisa</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-950/5 dark:divide-white/10">
                    @foreach ($receivables as $receivable)
                        <tr>
                            <td class="px-3 py-2">{{ $receivable->posTransaction?->transaction_number ?? '-' }}<br><span class="text-xs text-gray-500">{{ $receivable->transaction_date->format('d/m/Y') }}</span></td>
                            <td class="px-3 py-2 {{ $receivable->isOverdue() ? 'text-danger-600 dark:text-danger-400 font-medium' : '' }}">
                                {{ $receivable->due_date->format('d/m/Y') }}{{ $receivable->isOverdue() ? ' · menunggak' : '' }}
                            </td>
                            <td class="px-3 py-2 text-right">{{ $rupiah($receivable->outstanding_amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 font-semibold dark:bg-white/5">
                    <tr>
                        <td class="px-3 py-2" colspan="2">Total sisa tagihan</td>
                        <td class="px-3 py-2 text-right">{{ $rupiah($receivables->sum('outstanding_amount')) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</div>
