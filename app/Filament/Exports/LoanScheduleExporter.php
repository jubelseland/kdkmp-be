<?php

namespace App\Filament\Exports;

use App\Models\LoanSchedule;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;

class LoanScheduleExporter extends Exporter
{
    protected static ?string $model = LoanSchedule::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('loan.loan_number')
                ->label('Nomor Pinjaman'),

            ExportColumn::make('loan.member.full_name')
                ->label('Nama Anggota'),

            ExportColumn::make('installment_number')
                ->label('Angsuran Ke'),

            ExportColumn::make('due_date')
                ->label('Tanggal Jatuh Tempo')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y') : ''),

            ExportColumn::make('principal_amount')
                ->label('Pokok')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('interest_amount')
                ->label('Bunga')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('total_amount')
                ->label('Total Angsuran')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('paid_amount')
                ->label('Sudah Dibayar')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('remaining_amount')
                ->label('Sisa Pembayaran')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('status')
                ->label('Status')
                ->formatStateUsing(fn($state) => match ($state) {
                    'pending' => 'Belum Lunas',
                    'paid' => 'Sudah Lunas',
                    'overdue' => 'Terlambat',
                    'partial' => 'Sebagian',
                    default => ucfirst($state)
                }),

            ExportColumn::make('paid_date')
                ->label('Tanggal Bayar')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y') : '-'),

            ExportColumn::make('penalty_fee')
                ->label('Denda')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('penalty_paid')
                ->label('Denda Dibayar')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('penalty_remaining')
                ->label('Sisa Denda')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Ekspor jadwal angsuran telah selesai dan ' . Number::format($export->successful_rows) . ' ' . str('baris')->plural($export->successful_rows) . ' berhasil diekspor.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('baris')->plural($failedRowsCount) . ' gagal diekspor.';
        }

        return $body;
    }
}
