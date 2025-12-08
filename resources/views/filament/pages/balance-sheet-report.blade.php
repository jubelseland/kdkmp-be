<x-filament-panels::page>
  {{-- Content for displaying the Balance Sheet report --}}
  <div class="space-y-6">
    @php
    $balanceSheetData = $this->getBalanceSheetData();
    @endphp
    @include('filament.resources.balance-sheet-reports.components.balance-sheet-view', [
    'balanceSheetData' => $balanceSheetData
    ])
  </div>
</x-filament-panels::page>