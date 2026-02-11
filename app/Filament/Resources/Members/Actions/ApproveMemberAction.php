<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ApproveMemberAction
{
  public static function make(): Action
  {
    return Action::make('approve')
      ->label('Setujui')
      ->icon('heroicon-o-check-badge')
      ->color('success')
      ->visible(fn(Model $record): bool => $record->membership_status === 'pending')
      ->action(function (Member $record, array $data): void {
        // Validasi: Pastikan ada jenis simpanan yang aktif
        $activeSavingTypes = \App\Models\SavingType::where('cooperative_id', $record->cooperative_id)
          ->where('is_active', true)
          ->get();

        if ($activeSavingTypes->isEmpty()) {
          Notification::make()
            ->title('Tidak dapat menyetujui anggota')
            ->body('Belum ada jenis simpanan yang dibuat untuk koperasi ini. Silakan buat jenis simpanan terlebih dahulu (Simpanan Pokok, Wajib, dan Sukarela) sebelum menyetujui anggota.')
            ->danger()
            ->persistent()
            ->send();
          return;
        }

        // Cek jenis simpanan yang wajib ada
        $requiredSavingTypes = [
          'pokok' => 'Simpanan Pokok',
          'wajib' => 'Simpanan Wajib',
          'sukarela' => 'Simpanan Sukarela'
        ];

        $missingSavingTypes = [];

        foreach ($requiredSavingTypes as $keyword => $label) {
          $exists = $activeSavingTypes->contains(function ($savingType) use ($keyword) {
            return stripos($savingType->name, $keyword) !== false;
          });

          if (!$exists) {
            $missingSavingTypes[] = $label;
          }
        }

        if (!empty($missingSavingTypes)) {
          $missingList = implode(', ', $missingSavingTypes);
          Notification::make()
            ->title('Tidak dapat menyetujui anggota')
            ->body("Jenis simpanan berikut belum dikonfigurasi: {$missingList}. Silakan buat jenis simpanan tersebut terlebih dahulu.")
            ->danger()
            ->persistent()
            ->send();
          return;
        }

        try {
          $record->approve(Auth::id());

          Notification::make()
            ->title('Anggota Disetujui')
            ->body("Anggota '{$record->full_name}' telah disetujui dan rekening simpanan telah dibuat")
            ->success()
            ->send();
        } catch (\Exception $e) {
          Notification::make()
            ->title('Gagal menyetujui anggota')
            ->body($e->getMessage())
            ->danger()
            ->persistent()
            ->send();
        }
      })
      ->requiresConfirmation()
      ->modalHeading('Setujui Pendaftaran Anggota')
      ->modalDescription('Apakah Anda yakin ingin menyetujui pendaftaran anggota ini? Rekening simpanan akan dibuat otomatis')
      ->modalSubmitActionLabel('Setujui');
  }
}
