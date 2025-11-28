<x-filament-panels::page>
    {{-- Content untuk menampilkan laporan PHU --}}
    <div class="space-y-6">
        @php
        $incomeStatement = $this->getIncomeStatementData();
        @endphp
        @include('filament.resources.income-statement-reports.components.income-statement-view', [
        'incomeStatement' => $incomeStatement
        ])
    </div>
</x-filament-panels::page>