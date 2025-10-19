<?php

namespace App\Filament\Exports;

use App\Models\LoanPayment;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;

class LoanPaymentExporter extends Exporter
{
    protected static ?string $model = LoanPayment::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('reference_number')
                ->label('Nomor Referensi'),

            ExportColumn::make('loan.loan_number')
                ->label('Nomor Pinjaman'),

            ExportColumn::make('loan.member.full_name')
                ->label('Nama Anggota'),

            ExportColumn::make('loanSchedule.installment_number')
                ->label('Angsuran Ke'),

            ExportColumn::make('paymentMethod.name')
                ->label('Metode Pembayaran'),

            ExportColumn::make('amount')
                ->label('Total Pembayaran')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('principal_payment')
                ->label('Pembayaran Pokok')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('interest_payment')
                ->label('Pembayaran Bunga')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('late_fee_payment')
                ->label('Pembayaran Denda')
                ->formatStateUsing(fn($state) => 'Rp ' . number_format($state, 0, ',', '.')),

            ExportColumn::make('payment_date')
                ->label('Tanggal Pembayaran')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y') : ''),

            ExportColumn::make('status')
                ->label('Status')
                ->formatStateUsing(fn($state) => match ($state) {
                    'pending' => 'Menunggu',
                    'confirmed' => 'Dikonfirmasi',
                    'rejected' => 'Ditolak',
                    default => ucfirst($state)
                }),

            ExportColumn::make('notes')
                ->label('Catatan'),

            ExportColumn::make('processed_at')
                ->label('Tanggal Diproses')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('d/m/Y H:i') : '-'),

            ExportColumn::make('created_at')
                ->label('Tanggal Dibuat')
                ->formatStateUsing(fn($state) => \Carbon\Carbon::parse($state)->format('d/m/Y H:i')),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Ekspor pembayaran pinjaman telah selesai dan ' . Number::format($export->successful_rows) . ' ' . str('baris')->plural($export->successful_rows) . ' berhasil diekspor.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('baris')->plural($failedRowsCount) . ' gagal diekspor.';
        }

        return $body;
    }
}
