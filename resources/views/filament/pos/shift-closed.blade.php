{{-- Layar setelah tutup kasir: rekap akhir, cetak, lalu kembali ke form buka shift. --}}
@php
    $rupiah = fn ($amount): string => 'Rp '.number_format((float) $amount, 0, ',', '.');
    $summary = $closedShift->closing_summary ?? [];
    $difference = (float) $closedShift->cash_difference;
@endphp

<div class="app-pos-shift-gate">
    <div class="app-pos-shift-card">
        <div class="app-pos-shift-icon">
            <x-filament::icon icon="heroicon-o-check-circle" class="h-7 w-7" />
        </div>

        <div class="text-center">
            <h2 class="app-pos-shift-title">Shift ditutup</h2>
            <p class="app-pos-shift-text">
                {{ $closedShift->opened_at->format('d/m/Y H:i') }} – {{ $closedShift->closed_at?->format('H:i') }}
                · {{ $summary['transaction_count'] ?? 0 }} transaksi
            </p>
        </div>

        <dl class="app-pos-shift-summary w-full">
            <dt>Total penjualan</dt>
            <dd>{{ $rupiah($summary['gross_sales'] ?? 0) }}</dd>
            @foreach ($summary['payment_methods'] ?? [] as $method)
                <dt class="pl-3 text-gray-500">{{ $method['name'] }} ({{ $method['count'] }})</dt>
                <dd class="text-gray-500">{{ $rupiah($method['total']) }}</dd>
            @endforeach
        </dl>

        <dl class="app-pos-shift-summary app-pos-shift-summary-strong w-full">
            <dt>Uang seharusnya</dt>
            <dd>{{ $rupiah($closedShift->expected_cash) }}</dd>
            <dt>Uang dihitung</dt>
            <dd>{{ $rupiah($closedShift->counted_cash) }}</dd>
            <dt>Selisih</dt>
            <dd @class([
                'text-success-600 dark:text-success-400' => $difference === 0.0,
                'text-danger-600 dark:text-danger-400' => $difference < 0,
                'text-warning-600 dark:text-warning-400' => $difference > 0,
            ])>
                {{ $difference === 0.0 ? 'Sesuai' : ($difference < 0 ? '-' : '+').$rupiah(abs($difference)) }}
            </dd>
        </dl>

        @if (filled($closedShift->closing_note))
            <p class="w-full text-sm text-gray-600 dark:text-gray-300">
                <span class="font-medium">Catatan:</span> {{ $closedShift->closing_note }}
            </p>
        @endif

        <div class="flex w-full flex-col gap-2 sm:flex-row">
            <x-filament::button color="gray" icon="heroicon-m-printer" class="flex-1"
                wire:click="printShiftReport" wire:loading.attr="disabled" wire:target="printShiftReport">
                Cetak rekap
            </x-filament::button>
            <x-filament::button icon="heroicon-m-check" class="flex-1" wire:click="finishShiftReport">
                Selesai
            </x-filament::button>
        </div>
    </div>
</div>
