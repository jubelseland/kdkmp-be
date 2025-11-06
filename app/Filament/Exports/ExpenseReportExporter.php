<?php

namespace App\Filament\Exports;

use App\Models\CashLedger;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;

class ExpenseReportExporter extends Exporter
{
    protected static ?string $model = CashLedger::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('transaction_date')
                ->label('Tanggal Transaksi')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y H:i') : ''),

            ExportColumn::make('reference_number')
                ->label('No. Referensi'),

            ExportColumn::make('reference_type')
                ->label('Kategori Pengeluaran')
                ->formatStateUsing(fn($state) => match ($state) {
                    'loan' => 'Pencairan Pinjaman',
                    'saving_withdrawal' => 'Penarikan Simpanan',
                    default => ucfirst(str_replace('_', ' ', $state)),
                }),

            ExportColumn::make('description')
                ->label('Keterangan'),

            ExportColumn::make('member.full_name')
                ->label('Nama Anggota'),

            ExportColumn::make('paymentMethod.name')
                ->label('Metode Pembayaran'),

            ExportColumn::make('outflow')
                ->label('Jumlah Pengeluaran')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format((float) $state, 0, ',', '.')),

            ExportColumn::make('posted_at')
                ->label('Tanggal Posting')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y H:i') : '-'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Ekspor laporan pengeluaran telah selesai dan ' . Number::format($export->successful_rows) . ' ' . str('baris')->plural($export->successful_rows) . ' berhasil diekspor.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('baris')->plural($failedRowsCount) . ' gagal diekspor.';
        }

        return $body;
    }
}

