@php
    $resource = \App\Filament\Resources\TrialBalanceReports\TrialBalanceReportResource::class;
    $difference = $totals['debit'] - $totals['credit'];
    $balanced = abs($difference) < 0.01;
@endphp

<div class="fi-ta-content-footer" style="display:flex;flex-wrap:wrap;gap:8px 24px;align-items:center;justify-content:flex-end;padding:12px 16px;font-size:.875rem;border-top:1px solid rgba(128,128,128,.25);">
    <strong>Total</strong>
    <span>Debit <strong>{{ $resource::amountText($totals['debit']) }}</strong></span>
    <span>Kredit <strong>{{ $resource::amountText($totals['credit']) }}</strong></span>
    @if ($balanced)
        <x-filament::badge color="success">Seimbang</x-filament::badge>
    @else
        <x-filament::badge color="danger">Tidak seimbang, selisih Rp {{ number_format(abs($difference), 0, ',', '.') }}</x-filament::badge>
    @endif
</div>
