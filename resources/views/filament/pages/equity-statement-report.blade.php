<x-filament-panels::page>
  <!-- Content untuk menampilkan laporan Perubahan Ekuitas -->
  <div class="space-y-6">
    @php
    $equityData = $this->getEquityStatementData();
    @endphp
    @include('filament.resources.equity-statement-reports.components.equity-statement-view', [
    'equityData' => $equityData
    ])
  </div>
</x-filament-panels::page>