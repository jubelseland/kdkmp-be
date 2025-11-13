<?php

namespace App\Filament\Resources\JournalEntries\Actions;

use App\Services\JournalEntryService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

class GenerateClosingEntriesAction
{
  public static function make(): Action
  {
    return Action::make('generate_closing_entries')
      ->label('Generate Jurnal Penutup')
      ->icon('heroicon-o-document-plus')
      ->color('warning')
      ->form([
        DatePicker::make('start_date')
          ->label('Tanggal Mulai')
          ->required()
          ->default(now()->startOfMonth())
          ->native(false)
          ->displayFormat('d/m/Y')
          ->helperText('Pilih tanggal awal periode penutupan'),

        DatePicker::make('end_date')
          ->label('Tanggal Akhir')
          ->required()
          ->default(now()->endOfMonth())
          ->native(false)
          ->displayFormat('d/m/Y')
          ->after('start_date')
          ->helperText('Pilih tanggal akhir periode penutupan'),
      ])
      ->action(function (array $data): void {
        try {
          $cooperativeId = Auth::user()->cooperative_id;

          if (!$cooperativeId) {
            throw new \Exception("Cooperative ID tidak ditemukan. Pastikan Anda sudah login.");
          }

          $service = new JournalEntryService();
          $result = $service->generateClosingEntries(
            $cooperativeId,
            $data['start_date'],
            $data['end_date']
          );

          $journalCount = count($result['journals']);
          $shuAmount = $result['shu_amount'];

          if ($journalCount === 0) {
            Notification::make()
              ->title('Tidak Ada Jurnal Penutup')
              ->body('Tidak ada transaksi untuk periode yang dipilih.')
              ->warning()
              ->send();
            return;
          }

          $journalNumbers = collect($result['journals'])->pluck('journal_number')->implode(', ');

          Notification::make()
            ->title('Jurnal Penutup Berhasil Dibuat')
            ->body("Berhasil membuat {$journalCount} jurnal penutup: {$journalNumbers}. SHU: Rp " . number_format($shuAmount, 0, ',', '.') . ". Status: DRAFT (silakan review dan posting).")
            ->success()
            ->duration(10000)
            ->send();

        } catch (\Exception $e) {
          Notification::make()
            ->title('Gagal Generate Jurnal Penutup')
            ->body($e->getMessage())
            ->danger()
            ->send();
        }
      })
      ->modalWidth('md')
      ->modalSubmitActionLabel('Generate')
      ->modalCancelActionLabel('Batal');
  }
}

