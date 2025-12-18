<?php

namespace App\Filament\Resources\JournalEntries\Actions;

use App\Services\JournalEntryService;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;

class BulkPostJournalEntryAction
{
  public static function make(): BulkAction
  {
    return BulkAction::make('post')
      ->label('Post Jurnal')
      ->icon('heroicon-o-check-circle')
      ->color('success')
      ->requiresConfirmation()
      ->modalHeading('Post Jurnal')
      ->modalDescription(function ($records) {
        $draftCount = collect($records)->filter(function ($r) {
          return $r->status === 'draft';
        })->count();
        $totalCount = count($records);

        if ($draftCount < $totalCount) {
          $nonDraftCount = $totalCount - $draftCount;
          return "Anda akan mem-posting {$draftCount} jurnal draft. {$nonDraftCount} jurnal lainnya akan dilewati karena bukan status draft. Jurnal yang sudah di-posting tidak dapat diedit.";
        }

        return "Apakah Anda yakin ingin mem-posting {$draftCount} jurnal yang dipilih? Jurnal yang sudah di-posting tidak dapat diedit.";
      })
      ->modalSubmitActionLabel('Post')
      ->action(function ($records) {
        $service = new JournalEntryService();

        // Filter hanya jurnal draft yang bisa di-post
        $draftJournals = collect($records)->filter(function ($record) {
          return $record->status === 'draft';
        });

        if ($draftJournals->isEmpty()) {
          Notification::make()
            ->title('Tidak Ada Jurnal yang Dapat Di-posting')
            ->body('Semua jurnal yang dipilih sudah di-posting atau tidak dalam status draft.')
            ->warning()
            ->send();
          return;
        }

        // Validasi jurnal yang tidak seimbang atau tidak valid
        $invalidJournals = [];
        $validJournals = [];

        foreach ($draftJournals as $journal) {
          if (!$journal->canBePosted()) {
            $reasons = [];
            if ($journal->status !== 'draft') {
              $reasons[] = "status bukan 'draft'";
            }
            if (!$journal->isBalanced()) {
              $reasons[] = "tidak seimbang";
            }
            if ($journal->details()->count() < 2) {
              $reasons[] = "minimal 2 detail";
            }
            $invalidJournals[] = [
              'number' => $journal->journal_number,
              'reason' => implode(', ', $reasons),
            ];
          } else {
            $validJournals[] = $journal;
          }
        }

        // Tampilkan notifikasi jika ada jurnal yang tidak valid
        if (!empty($invalidJournals)) {
          $details = collect($invalidJournals)->map(function ($item) {
            return "• {$item['number']} - {$item['reason']}";
          })->implode("\n");

          $message = count($invalidJournals) === 1
            ? "Jurnal berikut tidak dapat di-posting:\n\n{$details}"
            : "Beberapa jurnal tidak dapat di-posting:\n\n{$details}";

          Notification::make()
            ->title('Jurnal Tidak Valid')
            ->body($message)
            ->warning()
            ->send();
        }

        // Post jurnal yang valid
        if (!empty($validJournals)) {
          $result = $service->postMultiple($validJournals);

          // Tampilkan notifikasi hasil
          if ($result['success'] > 0) {
            $successMessage = $result['success'] === 1
              ? '1 jurnal berhasil di-posting'
              : "{$result['success']} jurnal berhasil di-posting";

            Notification::make()
              ->title('Berhasil')
              ->body($successMessage)
              ->success()
              ->send();
          }

          // Tampilkan notifikasi untuk jurnal yang gagal
          if (!empty($result['failed'])) {
            $failedDetails = collect($result['failed'])->map(function ($item) {
              return "• {$item['journal_number']} - {$item['error']}";
            })->implode("\n");

            $failedMessage = count($result['failed']) === 1
              ? "Jurnal berikut gagal di-posting:\n\n{$failedDetails}"
              : "Beberapa jurnal gagal di-posting:\n\n{$failedDetails}";

            Notification::make()
              ->title('Gagal Posting')
              ->body($failedMessage)
              ->danger()
              ->send();
          }
        }
      })
      ->deselectRecordsAfterCompletion();
  }
}
