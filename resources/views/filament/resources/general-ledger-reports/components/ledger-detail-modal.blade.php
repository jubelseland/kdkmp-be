@php
use App\Livewire\GeneralLedgerDetailModal;
@endphp

@livewire(GeneralLedgerDetailModal::class, [
'accountCode' => $accountCode,
'startDate' => $startDate,
'endDate' => $endDate,
])