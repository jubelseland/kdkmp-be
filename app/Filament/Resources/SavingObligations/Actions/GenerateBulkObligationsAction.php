<?php

namespace App\Filament\Resources\SavingObligations\Actions;

use App\Models\Member;
use App\Models\SavingType;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GenerateBulkObligationsAction
{
  public static function make(): Action
  {
    return Action::make('generate_bulk')
      ->label('Generate Simpanan Wajib Bulanan')
      ->icon('heroicon-o-document-duplicate')
      ->color('info')
      ->modalHeading('Generate Tagihan Simpanan Wajib Bulanan')
      ->modalDescription('Generate tagihan untuk semua anggota aktif dengan jenis simpanan yang diaktifkan auto-generate bulanan.')
      ->form([
        Select::make('period_year')
          ->label('Tahun')
          ->options(function () {
            $currentYear = now()->year;
            $years = [];
            for ($i = $currentYear - 2; $i <= $currentYear + 2; $i++) {
              $years[$i] = $i;
            }
            return $years;
          })
          ->default(now()->year)
          ->required()
          ->searchable()
          ->preload(),

        Select::make('period_month')
          ->label('Bulan')
          ->options([
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
          ])
          ->default(now()->month)
          ->required()
          ->searchable()
          ->preload(),
      ])
      ->action(function (array $data) {
        $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

        if (!$cooperativeId) {
          Notification::make()
            ->title('Error')
            ->body('Tidak dapat menentukan koperasi. Pastikan Anda sudah login dengan akun yang valid.')
            ->danger()
            ->send();
          return;
        }

        $periodYear = (int) $data['period_year'];
        $periodMonth = (int) $data['period_month'];

        // Ambil semua jenis simpanan yang aktif dan auto-generate monthly
        $savingTypes = SavingType::where('cooperative_id', $cooperativeId)
          ->where('is_active', true)
          ->where('is_auto_generate_monthly', true)
          ->get();

        if ($savingTypes->isEmpty()) {
          Notification::make()
            ->title('Tidak Ada Jenis Simpanan')
            ->body('Tidak ada jenis simpanan yang diaktifkan untuk auto-generate bulanan. Silakan aktifkan fitur "Auto Generate Bulanan" di pengaturan jenis simpanan.')
            ->warning()
            ->send();
          return;
        }

        // Ambil semua anggota aktif
        $members = Member::where('cooperative_id', $cooperativeId)
          ->where('membership_status', 'active')
          ->get();

        if ($members->isEmpty()) {
          Notification::make()
            ->title('Tidak Ada Anggota Aktif')
            ->body('Tidak ada anggota aktif untuk generate tagihan.')
            ->warning()
            ->send();
          return;
        }

        $createdCount = 0;
        $skippedCount = 0;
        $errors = [];

        DB::beginTransaction();
        try {
          foreach ($savingTypes as $savingType) {
            foreach ($members as $member) {
              // Cek apakah anggota memiliki saving account untuk jenis simpanan ini
              $savingAccount = SavingAccount::where('member_id', $member->id)
                ->where('saving_type_id', $savingType->id)
                ->first();

              if (!$savingAccount) {
                // Skip jika tidak ada saving account
                continue;
              }

              // Cek apakah sudah ada tagihan untuk periode ini
              $existingObligation = SavingObligation::where('member_id', $member->id)
                ->where('saving_type_id', $savingType->id)
                ->where('period_year', $periodYear)
                ->where('period_month', $periodMonth)
                ->first();

              if ($existingObligation) {
                $skippedCount++;
                continue;
              }

              // Buat tagihan baru
              try {
                SavingObligation::create([
                  'cooperative_id' => $cooperativeId,
                  'member_id' => $member->id,
                  'saving_type_id' => $savingType->id,
                  'period_year' => $periodYear,
                  'period_month' => $periodMonth,
                  'obligated_amount' => $savingType->minimum_amount,
                  'paid_amount' => 0,
                  'remaining_amount' => $savingType->minimum_amount,
                  'status' => 'pending',
                  'is_release' => false, // Default belum di-release
                ]);
                $createdCount++;
              } catch (\Exception $e) {
                $errors[] = "Error untuk {$member->full_name} - {$savingType->name}: " . $e->getMessage();
              }
            }
          }

          DB::commit();

          $message = "Berhasil generate {$createdCount} tagihan";
          if ($skippedCount > 0) {
            $message .= ", {$skippedCount} tagihan dilewati (sudah ada)";
          }

          Notification::make()
            ->title('Generate Tagihan Berhasil')
            ->body($message)
            ->success()
            ->send();

          if (!empty($errors)) {
            Notification::make()
              ->title('Beberapa Error Terjadi')
              ->body(implode("\n", array_slice($errors, 0, 5)))
              ->warning()
              ->send();
          }
        } catch (\Exception $e) {
          DB::rollBack();
          Notification::make()
            ->title('Error')
            ->body('Terjadi error saat generate tagihan: ' . $e->getMessage())
            ->danger()
            ->send();
        }
      });
  }
}
