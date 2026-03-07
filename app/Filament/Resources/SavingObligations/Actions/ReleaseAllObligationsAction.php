<?php

namespace App\Filament\Resources\SavingObligations\Actions;

use App\Models\SavingObligation;
use App\Services\NotificationService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ReleaseAllObligationsAction
{
  public static function make(): Action
  {
    return Action::make('release_all')
      ->label('Release Semua Tagihan')
      ->icon('heroicon-o-eye')
      ->color('info')
      ->modalHeading('Release Semua Tagihan Berdasarkan Periode')
      ->modalDescription('Release semua tagihan agar tagihan terlihat oleh anggota.')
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

        DB::beginTransaction();
        try {
          // Release tagihan berdasarkan periode
          $obligations = SavingObligation::where('cooperative_id', $cooperativeId)
            ->where('period_year', $periodYear)
            ->where('period_month', $periodMonth)
            ->where('is_release', false)
            ->get();

          if ($obligations->isEmpty()) {
            Notification::make()
              ->title('Tidak Ada Tagihan')
              ->body('Tidak ada tagihan yang bisa di-release untuk periode ' . $periodMonth . '/' . $periodYear . '. Semua tagihan mungkin sudah di-release.')
              ->warning()
              ->send();
            DB::rollBack();
            return;
          }

          $releasedCount = 0;
          $errors = [];

          foreach ($obligations as $obligation) {
            try {
              $obligation->update(['is_release' => true]);

              // Send notification to member about new obligation
              NotificationService::notifyMemberObligationReleased($obligation->member, $obligation);

              $releasedCount++;
            } catch (\Exception $e) {
              $errors[] = "Error untuk {$obligation->member->full_name} - {$obligation->savingType->name}: " . $e->getMessage();
            }
          }

          DB::commit();

          $monthNames = [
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
            12 => 'Desember'
          ];

          Notification::make()
            ->title('Release Berhasil')
            ->body("Berhasil release {$releasedCount} tagihan untuk periode " . $monthNames[$periodMonth] . " {$periodYear}")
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
            ->body('Terjadi error saat release tagihan: ' . $e->getMessage())
            ->danger()
            ->send();
        }
      })
      ->requiresConfirmation()
      ->modalSubmitActionLabel('Release');
  }
}
