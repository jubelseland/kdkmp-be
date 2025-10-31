<?php

namespace App\Filament\Exports;

use App\Models\CashLedger;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

class CashLedgerExporter extends Exporter
{
    protected static ?string $model = CashLedger::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('transaction_date')
                ->label('Tanggal Transaksi')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y H:i') : ''),

            ExportColumn::make('reference_type')
                ->label('Sumber')
                ->formatStateUsing(fn($state) => match ($state) {
                    'order' => 'Transaksi Marketplace',
                    'loan' => 'Pinjaman',
                    'loan_payment' => 'Pembayaran Pinjaman',
                    'saving_transaction' => 'Transaksi Simpanan',
                    'saving_withdrawal' => 'Penarikan Simpanan',
                    default => ucfirst(str_replace('_', ' ', $state)),
                }),

            ExportColumn::make('reference_number')
                ->label('No. Referensi'),

            ExportColumn::make('inflow')
                ->label('Debit (Masuk)')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format((float) $state, 0, ',', '.')),

            ExportColumn::make('outflow')
                ->label('Kredit (Keluar)')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format((float) $state, 0, ',', '.')),

            ExportColumn::make('running_balance')
                ->label('Saldo')
                ->formatStateUsing(function ($state, $record) {
                    // Hitung running balance dengan query SUM sampai record ini
                    if (!$record) {
                        return 'Rp 0';
                    }

                    $balance = CashLedger::where('cooperative_id', $record->cooperative_id)
                        ->where(function ($query) use ($record) {
                            $query->where('transaction_date', '<', $record->transaction_date)
                                ->orWhere(function ($q) use ($record) {
                                    $q->where('transaction_date', '=', $record->transaction_date)
                                        ->where('id', '<=', $record->id);
                                });
                        })
                        ->where('status', 'posted')
                        ->sum(DB::raw('inflow - outflow'));

                    return 'Rp ' . number_format((float) $balance, 0, ',', '.');
                }),

            ExportColumn::make('description')
                ->label('Keterangan'),

            ExportColumn::make('status')
                ->label('Status')
                ->formatStateUsing(fn($state) => match ($state) {
                    'posted' => 'Diposting',
                    'reversed' => 'Dibatalkan',
                    default => ucfirst($state),
                }),

            ExportColumn::make('posted_at')
                ->label('Dibuat Pada')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y H:i') : '-'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Ekspor buku besar telah selesai dan ' . Number::format($export->successful_rows) . ' ' . str('baris')->plural($export->successful_rows) . ' berhasil diekspor.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('baris')->plural($failedRowsCount) . ' gagal diekspor.';
        }

        return $body;
    }
}
