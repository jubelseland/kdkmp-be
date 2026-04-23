<?php

namespace App\Filament\Resources\SavingTransactions\Pages;

use App\Filament\Resources\SavingTransactions\SavingTransactionResource;
use App\Filament\Resources\SavingTransactions\Schemas\SavingTransactionForm;
use App\Models\SavingAccount;
use App\Services\SavingTransactionSettlementService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateSavingTransaction extends CreateRecord
{
    protected static string $resource = SavingTransactionResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Buat Transaksi Simpanan';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Auto-generate reference number jika belum ada
        if (empty($data['reference_number'])) {
            $data['reference_number'] = SavingTransactionForm::generateReferenceNumber();
        }

        // Set balance_before dari saldo rekening saat ini
        if (isset($data['saving_account_id'])) {
            $savingAccount = SavingAccount::find($data['saving_account_id']);
            $data['balance_before'] = $savingAccount ? $savingAccount->balance : 0;
        } else {
            $data['balance_before'] = 0;
        }

        // Set default values
        $data['balance_after'] = $data['balance_before']; // Sama dengan balance_before untuk pending
        $data['confirmation_status'] = 'pending';
        $data['processed_by'] = null; // Belum diproses

        return $data;
    }

    protected function afterCreate(): void
    {
        app(SavingTransactionSettlementService::class)->settle($this->record, Auth::id());
    }
}
