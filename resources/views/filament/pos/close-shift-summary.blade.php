{{-- Isi modal Tutup kasir: rekap shift berjalan sebelum kasir mengisi uang yang dihitung. --}}
@php
    $rupiah = fn ($amount): string => 'Rp '.number_format((float) $amount, 0, ',', '.');
@endphp

@if ($summary)
<div class="space-y-4">
    {{-- Transaksi offline yang belum terkirim belum masuk hitungan di bawah. --}}
    <div x-data="{ pending: window.PosOffline?.state.pending ?? 0 }"
        x-on:pos-offline.window="pending = $event.detail.pending"
        x-show="pending > 0" x-cloak
        class="rounded-lg bg-warning-50 p-3 text-sm text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">
        <span x-text="pending"></span> transaksi offline belum terkirim dan belum masuk rekap ini.
        Tunggu sampai internet tersambung dan antrean kosong sebelum menutup shift.
    </div>

    <dl class="app-pos-shift-summary">
        <dt>Transaksi selesai</dt>
        <dd>{{ $summary['transaction_count'] }}</dd>
        @if ($summary['refunded_count'] > 0)
            <dt>Retur</dt>
            <dd>{{ $summary['refunded_count'] }}</dd>
        @endif
        <dt>Total penjualan</dt>
        <dd>{{ $rupiah($summary['gross_sales']) }}</dd>
        @if ($summary['discount_total'] > 0)
            <dt>Diskon diberikan</dt>
            <dd>{{ $rupiah($summary['discount_total']) }}</dd>
        @endif
        @if (($summary['credit_sales'] ?? 0) > 0)
            <dt>Penjualan kredit anggota <span class="text-gray-400">(tidak masuk laci)</span></dt>
            <dd>{{ $rupiah($summary['credit_sales']) }}</dd>
        @endif
    </dl>

    @if ($summary['payment_methods'] !== [])
        <div>
            <p class="app-pos-shift-label mb-1">Per metode bayar</p>
            <dl class="app-pos-shift-summary">
                @foreach ($summary['payment_methods'] as $method)
                    <dt>{{ $method['name'] }} <span class="text-gray-400">({{ $method['count'] }})</span></dt>
                    <dd>{{ $rupiah($method['total']) }}</dd>
                @endforeach
            </dl>
        </div>
    @endif

    <dl class="app-pos-shift-summary app-pos-shift-summary-strong">
        <dt>Modal awal</dt>
        <dd>{{ $rupiah($summary['opening_cash']) }}</dd>
        <dt>Penjualan tunai</dt>
        <dd>{{ $rupiah($summary['cash_sales']) }}</dd>
        @if (($summary['cash_refunds'] ?? 0) > 0)
            <dt>Uang retur shift lain</dt>
            <dd>-{{ $rupiah($summary['cash_refunds']) }}</dd>
        @endif
        @if (($summary['receivable_cash_payments'] ?? 0) > 0)
            <dt>Pelunasan kredit tunai</dt>
            <dd>{{ $rupiah($summary['receivable_cash_payments']) }}</dd>
        @endif
        @if (($summary['receivable_cash_refunds'] ?? 0) > 0)
            <dt>Kelebihan bayar dikembalikan</dt>
            <dd>-{{ $rupiah($summary['receivable_cash_refunds']) }}</dd>
        @endif
        <dt>Uang seharusnya di laci</dt>
        <dd>{{ $rupiah($summary['expected_cash']) }}</dd>
    </dl>
</div>
@else
<p class="text-sm text-gray-500">Shift ini sudah ditutup.</p>
@endif
