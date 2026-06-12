<?php

namespace App\Livewire;

use App\Models\ChartOfAccount;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Livewire\Component;

class GeneralLedgerDetailModal extends Component
{
    public string $accountCode;

    public ?string $startDate = null;

    public ?string $endDate = null;

    protected FinancialReportService $financialReportService;

    public function boot(FinancialReportService $financialReportService)
    {
        $this->financialReportService = $financialReportService;
    }

    public function mount(string $accountCode, ?string $startDate = null, ?string $endDate = null)
    {
        $this->accountCode = $accountCode;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    public function getLedgerDataProperty()
    {
        $cooperativeId = Filament::getTenant()?->id;

        if (! $cooperativeId) {
            return null;
        }

        // Use provided dates or default to current month
        $startDate = $this->startDate ?? Carbon::now()->startOfMonth()->format('Y-m-d');
        $endDate = $this->endDate ?? Carbon::now()->format('Y-m-d');

        return $this->financialReportService->getGeneralLedger(
            $cooperativeId,
            $this->accountCode,
            $startDate,
            $endDate
        );
    }

    public function getAccountProperty()
    {
        $cooperativeId = Filament::getTenant()?->id;

        if (! $cooperativeId) {
            return null;
        }

        return ChartOfAccount::query()
            ->forCooperative($cooperativeId)
            ->where('code', $this->accountCode)
            ->first();
    }

    public function render()
    {
        $ledgerData = $this->ledgerData;
        $account = $this->account;

        if (! $ledgerData || ! $account) {
            return view('livewire.general-ledger-detail-modal', [
                'error' => 'Data tidak ditemukan',
            ]);
        }

        return view('livewire.general-ledger-detail-modal', [
            'ledgerData' => $ledgerData,
            'account' => $account,
        ]);
    }
}
