<?php

namespace App\Filament\Exports;

use App\Models\Member;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Number;

class MemberExporter extends Exporter
{
    protected static ?string $model = Member::class;

    public static function getColumns(): array
    {
        return [
            // Header selaras dengan exampleHeader import
            ExportColumn::make('full_name')
                ->label('Nama Lengkap'),
            ExportColumn::make('member_number')
                ->label('Nomor Anggota'),
            ExportColumn::make('nik')
                ->label('NIK'),
            ExportColumn::make('birth_place')
                ->label('Tempat Lahir'),
            ExportColumn::make('birth_date')
                ->label('Tanggal Lahir')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('Y-m-d') : null),
            ExportColumn::make('gender')
                ->label('Jenis Kelamin (L/P)')
                ->formatStateUsing(function ($state) {
                    if ($state === 'male') return 'L';
                    if ($state === 'female') return 'P';
                    return $state;
                }),
            ExportColumn::make('address')
                ->label('Alamat')
                ->limit(100),
            ExportColumn::make('phone')
                ->label('No. Telepon'),
            ExportColumn::make('occupation')
                ->label('Pekerjaan'),
            ExportColumn::make('education')
                ->label('Pendidikan'),
            ExportColumn::make('monthly_income')
                ->label('Penghasilan Bulanan'),
            ExportColumn::make('emergency_contact_name')
                ->label('Nama Kontak Darurat'),
            ExportColumn::make('emergency_contact_phone')
                ->label('No. Telepon Kontak Darurat'),
            ExportColumn::make('membership_status')
                ->label('Status Keanggotaan'),
            ExportColumn::make('join_date')
                ->label('Tanggal Bergabung')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('Y-m-d') : null),
            ExportColumn::make('resign_date')
                ->label('Tanggal Keluar')
                ->formatStateUsing(fn($state) => $state ? \Carbon\Carbon::parse($state)->format('Y-m-d') : null),
            // Kolom Email User opsional untuk round-trip impor
            ExportColumn::make('user.email')
                ->label('Email'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your member export has completed and ' . Number::format($export->successful_rows) . ' ' . str('row')->plural($export->successful_rows) . ' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('row')->plural($failedRowsCount) . ' failed to export.';
        }

        return $body;
    }
}
