<?php

namespace App\Filament\Imports;

use App\Models\SavingTransaction;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;
use Illuminate\Support\Facades\Auth;
use App\Filament\Resources\SavingTransactions\Schemas\SavingTransactionForm;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;

class SavingTransactionImporter extends Importer
{
    protected static ?string $model = SavingTransaction::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('savingAccount')
                ->requiredMapping()
                ->relationship(
                    resolveUsing: function (?SavingTransaction $record, string $state) {
                        // Cari rekening berdasarkan account_number dan tenant sedang login
                        return SavingAccount::where('account_number', $state)
                            ->when(Auth::user()?->cooperative_id, function ($q, $coopId) {
                                $q->where('cooperative_id', $coopId);
                            })
                            ->first();
                    }
                )
                ->rules(['required'])
                ->example('2025003001')
                ->exampleHeader('Rekening Simpanan (No. Rekening)')
                ->guess(['Rekening Simpanan', 'No. Rekening', 'no_rekening', 'account_number']),
            ImportColumn::make('transaction_type')
                ->requiredMapping()
                ->rules(['required', 'in:pokok,wajib,sukarela,penarikan'])
                ->example('sukarela')
                ->exampleHeader('Jenis Transaksi (pokok|wajib|sukarela|penarikan)')
                ->guess(['Jenis Transaksi (pokok|wajib|sukarela|penarikan)']),
            ImportColumn::make('amount')
                ->requiredMapping()
                ->numeric()
                ->rules(['required', 'numeric', 'min:0'])
                ->example('20000')
                ->exampleHeader('Jumlah')
                ->guess(['amount', 'jumlah', 'jumlah-transaksi']),
            ImportColumn::make('paymentMethod')
                ->requiredMapping()
                ->relationship(
                    resolveUsing: function (?SavingTransaction $record, string $state) {
                        return PaymentMethod::where('type', $state)->first();
                    }
                )
                ->rules(['required', 'in:cash,bank_transfer,qris,ewallet,other'])
                ->example('bank_transfer')
                ->exampleHeader('Metode Pembayaran (cash|bank_transfer|qris|ewallet|other)')
                ->guess(['Metode Pembayaran (cash|bank_transfer|qris|ewallet|other)']),
            ImportColumn::make('transaction_date')
                ->requiredMapping()
                ->rules(['required', 'date'])
                ->example('2025-10-10')
                ->exampleHeader('Tanggal Transaksi')
                ->guess(['transaction_date', 'Tanggal Transaksi', 'tanggal-transaksi']),
        ];
    }

    public function resolveRecord(): SavingTransaction
    {
        return new SavingTransaction();
    }

    public function beforeSave(): void
    {
        // cooperative_id otomatis dari tenant saat ini
        $this->record->cooperative_id = Auth::user()?->cooperative_id;

        // reference_number auto-generate jika kosong / AUTO
        if (empty($this->record->reference_number) || strtoupper(trim((string) $this->record->reference_number)) === 'AUTO') {
            $this->record->reference_number = SavingTransactionForm::generateReferenceNumber();
        }

        // Samakan logic dengan create transaksi:
        // - balance_before diambil dari saldo rekening saat ini
        // - balance_after diset sama dengan balance_before (pending)
        // - confirmation_status = pending
        // - processed_by = null (belum diproses)
        if ($this->record->savingAccount) {
            $currentBalance = (float) ($this->record->savingAccount->balance ?? 0);
            $this->record->balance_before = $currentBalance;
        } else {
            $this->record->balance_before = 0;
        }

        $this->record->balance_after = $this->record->balance_before;
        $this->record->confirmation_status = 'pending';
        $this->record->processed_by = null;
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Your saving transaction import has completed and ' . Number::format($import->successful_rows) . ' ' . str('row')->plural($import->successful_rows) . ' imported.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('row')->plural($failedRowsCount) . ' failed to import.';
        }

        return $body;
    }
}
