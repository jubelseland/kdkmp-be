{{--
    Ringkasan sederhana di atas kolom Jumlah bayar: hanya sisa piutang.
    Saldo simpanan hanya bila cara bayar Potong Simpanan; "paling banyak dibayar" hanya bila berbeda dari sisa piutang.
    Variabel: $member, $preview (MemberCreditService::previewPayment), $method.
--}}
@php
    $rupiah = fn ($amount): string => 'Rp'.number_format((float) $amount, 0, ',', '.');
    $isSaving = $method === \App\Models\MemberReceivablePayment::METHOD_SAVING_DEDUCTION;
    $showMax = abs($preview['max_amount'] - $preview['outstanding']) > 0.009;
@endphp
<div class="space-y-1" style="font-size:1rem" data-member-credit-summary>
    <p class="font-semibold text-gray-950 dark:text-white" data-summary="outstanding">Sisa piutang: {{ $rupiah($preview['outstanding']) }}</p>
    @if ($isSaving)
        <p class="text-gray-700 dark:text-gray-200" style="font-size:.9375rem" data-summary="savings-balance">
            Saldo Simpanan Sukarela: {{ $preview['has_savings_account'] ? $rupiah($preview['savings_balance']) : 'belum punya rekening' }}
        </p>
        @if ($preview['savings_held'] > 0)
            <p class="text-warning-600 dark:text-warning-400" style="font-size:.8125rem" data-summary="savings-held">{{ $rupiah($preview['savings_held']) }} ditahan untuk penarikan yang belum dicairkan.</p>
        @endif
    @endif
    @if ($showMax)
        <p class="text-gray-700 dark:text-gray-200" style="font-size:.9375rem" data-summary="max-amount">Paling banyak bisa dibayar: {{ $rupiah($preview['max_amount']) }}</p>
    @endif
    @if ($preview['pending_transfers'] > 0)
        <p class="text-warning-600 dark:text-warning-400" style="font-size:.8125rem">{{ $rupiah($preview['pending_transfers']) }} masih menunggu konfirmasi transfer.</p>
    @endif
</div>
