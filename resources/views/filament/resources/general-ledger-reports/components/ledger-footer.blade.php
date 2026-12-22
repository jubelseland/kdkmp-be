@php
    $balanced = abs($totals['closing_net']) < 0.01 && abs($totals['period_debit'] - $totals['period_credit']) < 0.01;
@endphp

<div class="fi-ta-content-footer" style="display:flex;flex-wrap:wrap;gap:8px 24px;align-items:center;justify-content:flex-end;padding:12px 16px;font-size:.875rem;border-top:1px solid rgba(128,128,128,.25);">
    <strong>Total periode</strong>
    <span>Debit <strong>{{ \App\Filament\Resources\GeneralLedgerReports\GeneralLedgerReportResource::amountText($totals['period_debit']) }}</strong></span>
    <span>Kredit <strong>{{ \App\Filament\Resources\GeneralLedgerReports\GeneralLedgerReportResource::amountText($totals['period_credit']) }}</strong></span>
    @if ($balanced)
        <x-filament::badge color="success">Seimbang</x-filament::badge>
    @else
        <x-filament::badge color="danger">
            Tidak seimbang, selisih {{ \App\Filament\Resources\GeneralLedgerReports\GeneralLedgerReportResource::balanceText(max($totals['closing_net'], 0), max(-$totals['closing_net'], 0)) }}
        </x-filament::badge>
    @endif
</div>
