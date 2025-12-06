<?php

namespace App\Filament\Imports;

use App\Models\Cooperative;
use App\Models\Village;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;

class CooperativeImporter extends Importer
{
  protected static ?string $model = Cooperative::class;

  public static function getColumns(): array
  {
    return [
      ImportColumn::make('name')
        ->exampleHeader('Nama Koperasi')
        ->requiredMapping()
        ->rules(['required', 'max:255'])
        ->guess(['name', 'nama koperasi', 'nama', 'cooperative_name'])
        ->example('Koperasi Serba Usaha Sejahtera'),

      ImportColumn::make('legal_number')
        ->exampleHeader('Nomor Badan Hukum')
        ->requiredMapping()
        ->rules(['required', 'max:100', 'distinct'])
        ->guess(['legal_number', 'nomor badan hukum', 'no badan hukum', 'no. badan hukum', 'nomor-badan-hukum', 'nobh'])
        ->example('1234/BH/2024'),

      ImportColumn::make('village')
        ->exampleHeader('Desa/Kelurahan (Nama atau Kode)')
        ->relationship(
          resolveUsing: function (?string $state): ?Village {
            if (blank($state)) {
              return null;
            }

            $state = trim($state);

            // Cari berdasarkan kode terlebih dahulu
            $village = Village::where('code', $state)->first();

            // Jika tidak ditemukan, cari berdasarkan nama
            if (!$village) {
              // Coba dengan format "Desa X" atau "Kelurahan X"
              $village = Village::where('name', $state)->first();

              // Jika masih tidak ditemukan, coba tanpa prefix
              if (!$village) {
                $village = Village::where('name', 'like', '%' . $state . '%')->first();
              }
            }

            return $village;
          }
        )
        ->rules(['nullable'])
        ->guess(['village', 'desa', 'kelurahan', 'desa/kelurahan', 'village_name', 'village_code', 'Desa/Kelurahan (Nama atau Kode)'])
        ->example('Kosambi'),

      ImportColumn::make('address')
        ->exampleHeader('Alamat')
        ->rules(['nullable', 'max:500'])
        ->guess(['address', 'alamat'])
        ->example('Jl. Raya Kosambi No. 123, Tangerang'),

      ImportColumn::make('phone')
        ->exampleHeader('Nomor Telepon')
        ->castStateUsing(function (?string $state): ?string {
          if (blank($state)) {
            return null;
          }
          // Bersihkan format nomor telepon
          $digits = preg_replace('/\D+/', '', (string) $state);
          if (strlen($digits) >= 9 && str_starts_with($digits, '8')) {
            $digits = '0' . $digits;
          }
          return $digits;
        })
        ->rules(['nullable', 'max:20'])
        ->guess(['Nomor Telepon', 'phone', 'telepon', 'no telepon', 'no. telepon', 'hp', 'no hp', 'no. hp', 'phone_number'])
        ->example('02112345678'),

      ImportColumn::make('email')
        ->exampleHeader('Email')
        ->rules(['nullable', 'email', 'max:255'])
        ->guess(['email', 'email koperasi', 'cooperative_email'])
        ->example('info@koperasi.com'),

      ImportColumn::make('established_date')
        ->exampleHeader('Tanggal Berdiri')
        ->rules(['nullable', 'date'])
        ->guess(['established_date', 'tanggal berdiri', 'tgl berdiri', 'tanggal-berdiri', 'tanggal_berdiri'])
        ->example('2024-01-15'),
    ];
  }

  public function resolveRecord(): Cooperative
  {
    // Gunakan legal_number sebagai unique identifier
    return Cooperative::firstOrNew([
      'legal_number' => $this->data['legal_number'],
    ]);
  }

  protected function beforeSave(): void
  {
    // Set default status jika kosong
    if (empty($this->record->status)) {
      $this->record->status = 'active';
    }
  }

  public static function getCompletedNotificationBody(Import $import): string
  {
    $body = 'Import data koperasi telah selesai dan ' . Number::format($import->successful_rows) . ' ' . str('baris')->plural($import->successful_rows) . ' berhasil diimpor.';

    if ($failedRowsCount = $import->getFailedRowsCount()) {
      $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('baris')->plural($failedRowsCount) . ' gagal diimpor.';
    }

    return $body;
  }
}
