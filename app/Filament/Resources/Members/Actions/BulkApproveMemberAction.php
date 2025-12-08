<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class BulkApproveMemberAction
{
  public static function make(): BulkAction
  {
    return BulkAction::make('bulk_approve')
      ->label('Setujui Terpilih')
      ->icon('heroicon-o-check-badge')
      ->color('success')
      ->requiresConfirmation()
      ->modalHeading('Setujui Pendaftaran Anggota Terpilih')
      ->modalDescription('Apakah Anda yakin ingin menyetujui semua anggota yang dipilih? Rekening simpanan akan dibuat otomatis untuk setiap anggota.')
      ->modalSubmitActionLabel('Setujui')
      ->action(function ($records) {
        $approvedCount = 0;

        /** @var \Illuminate\Support\Collection|\Illuminate\Database\Eloquent\Collection $records */
        foreach ($records as $record) {
          // Hanya proses anggota yang statusnya pending
          if ($record->membership_status !== 'pending') {
            continue;
          }

          try {
            $record->approve(Auth::id());
            $approvedCount++;
          } catch (\Exception $e) {
            // Log error tapi lanjutkan ke record berikutnya
            Log::error("Gagal approve anggota {$record->id}: " . $e->getMessage());
          }
        }

        if ($approvedCount > 0) {
          Notification::make()
            ->title("{$approvedCount} anggota berhasil disetujui")
            ->body('Rekening simpanan telah dibuat otomatis untuk setiap anggota')
            ->success()
            ->send();
        } else {
          Notification::make()
            ->title('Tidak ada anggota pending yang diproses')
            ->body('Semua anggota yang dipilih sudah memiliki status selain pending')
            ->warning()
            ->send();
        }
      });
  }
}
