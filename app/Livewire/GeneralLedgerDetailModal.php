<?php

namespace App\Livewire;

use App\Models\ChartOfAccount;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class GeneralLedgerDetailModal extends Component
{
    public string $accountCode;

    public ?string $startDate = null;

    public ?string $endDate = null;

    /** Tanggal mulai asli dari filter halaman, untuk kembali setelah melihat dari awal pembukuan. */
    public ?string $originalStartDate = null;

    protected FinancialReportService $financialReportService;

    public function boot(FinancialReportService $financialReportService)
    {
        $this->financialReportService = $financialReportService;
    }

    public function mount(string $accountCode, ?string $startDate = null, ?string $endDate = null)
    {
        $this->accountCode = $accountCode;
        $this->startDate = $startDate;
        $this->originalStartDate = $startDate;
        $this->endDate = $endDate;
    }

    /** Buka riwayat sejak jurnal pertama akun ini, sehingga saldo awal terurai menjadi jurnal-jurnalnya. */
    public function showFromBeginning(): void
    {
        $cooperativeId = Filament::getTenant()?->id;
        $account = $this->account;

        if (! $cooperativeId || ! $account) {
            return;
        }

        $first = DB::table('journal_entry_details as d')
            ->join('journal_entries as j', 'j.id', '=', 'd.journal_entry_id')
            ->where('j.cooperative_id', $cooperativeId)
            ->where('j.status', 'posted')
            ->whereNull('j.deleted_at')
            ->where('d.chart_of_account_id', $account->id)
            ->min('j.journal_date');

        if ($first) {
            $this->startDate = Carbon::parse($first)->format('Y-m-d');
        }
    }

    public function backToSelectedPeriod(): void
    {
        $this->startDate = $this->originalStartDate;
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
