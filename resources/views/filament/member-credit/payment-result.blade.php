{{--
    Hasil pembayaran dalam satu kalimat, peringatan shift (hanya bila tunai dan tidak ada shift terbuka),
    dan rincian tagihan yang dilunasi (tertua dulu) yang bisa dibuka dan ditutup.
    Variabel: $member, $preview, $method, $noShift.
--}}
@php
    $rupiah = fn ($amount): string => 'Rp'.number_format((float) $amount, 0, ',', '.');
    $isSaving = $method === \App\Models\MemberReceivablePayment::METHOD_SAVING_DEDUCTION;
    $isTransfer = $method === \App\Models\MemberReceivablePayment::METHOD_BANK_TRANSFER;
    $isCash = $method === \App\Models\MemberReceivablePayment::METHOD_CASH;
    $hasAmount = $preview['amount'] > 0;
@endphp
<div class="space-y-2" style="font-size:.9375rem" data-member-credit-result>
    @if ($preview['error'])
        <p class="font-medium text-danger-600 dark:text-danger-400" data-summary="error">{{ $preview['error'] }}</p>
    @elseif ($hasAmount)
        <p class="font-semibold text-gray-950 dark:text-white" data-summary="result">
            @if ($isTransfer)
                Transfer {{ $rupiah($preview['applied_total']) }} dicatat dan menunggu konfirmasi. Sisa piutang masih {{ $rupiah($preview['remaining_debt']) }} sampai transfer dikonfirmasi.
            @else
                Bayar {{ $rupiah($preview['applied_total']) }}, sisa piutang menjadi {{ $rupiah($preview['remaining_debt']) }}
            @endif
        </p>
        @if ($isSaving && $preview['savings_after'] !== null)
            <p class="text-gray-700 dark:text-gray-200" data-summary="savings-after">Saldo simpanan menjadi {{ $rupiah($preview['savings_after']) }}</p>
        @endif
    @endif

    @if ($isCash && $noShift)
        <p class="text-warning-600 dark:text-warning-400" style="font-size:.8125rem" data-summary="no-shift">Anda belum membuka shift kasir, jadi uang tunai dicatat ke kas koperasi.</p>
    @endif

    @if (! empty($preview['lines']))
        <div x-data="{ open: false }">
            <button type="button" x-on:click="open = ! open" class="font-medium text-primary-600 underline dark:text-primary-400" style="font-size:.875rem">
                <span x-show="! open">Lihat rincian tagihan</span>
                <span x-show="open" x-cloak>Tutup rincian tagihan</span>
            </button>
            <div x-show="open" x-cloak class="mt-2 space-y-2" data-summary="details">
                <p class="text-gray-500 dark:text-gray-400" style="font-size:.8125rem">Tagihan dilunasi dari yang paling lama.</p>
                <div class="rounded-lg ring-1 ring-gray-950/5 dark:ring-white/10">
                    <table class="w-full text-left" style="font-size:.8125rem">
                        <thead class="bg-gray-50 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                            <tr>
                                <th class="px-2 py-1.5 font-medium">No. transaksi</th>
                                <th class="px-2 py-1.5 font-medium">Jatuh tempo</th>
                                <th class="px-2 py-1.5 text-right font-medium">Sisa tagihan</th>
                                <th class="px-2 py-1.5 text-right font-medium">Dibayar</th>
                                <th class="px-2 py-1.5 text-right font-medium">Sisa sesudah</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-950/5 dark:divide-white/10">
                            @foreach ($preview['lines'] as $line)
                                <tr data-summary-line="{{ $line['receivable_id'] }}">
                                    <td class="break-all px-2 py-1.5">{{ $line['transaction_number'] ?? '-' }}<span class="block text-xs text-gray-500">{{ $line['transaction_date'] }}</span></td>
                                    <td class="px-2 py-1.5 {{ $line['overdue'] ? 'font-medium text-danger-600 dark:text-danger-400' : '' }}">{{ $line['due_date'] }}{{ $line['overdue'] ? ' · menunggak' : '' }}</td>
                                    <td class="whitespace-nowrap px-2 py-1.5 text-right">{{ $rupiah($line['outstanding']) }}</td>
                                    <td class="whitespace-nowrap px-2 py-1.5 text-right {{ $line['applied'] > 0 ? 'font-semibold text-success-600 dark:text-success-400' : 'text-gray-400' }}">{{ $line['applied'] > 0 ? $rupiah($line['applied']) : '-' }}</td>
                                    <td class="whitespace-nowrap px-2 py-1.5 text-right">{{ $rupiah($line['remaining']) }}@if ($line['applied'] > 0 && $line['remaining'] <= 0)<span class="block text-xs text-success-600 dark:text-success-400">lunas</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
