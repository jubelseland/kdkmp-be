<?php

namespace App\Filament\Resources\Members\Actions;

use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class BulkRejectMemberAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('bulk_reject')
            ->authorize(fn (): bool => Auth::user()?->can('Update:Member') ?? false)
            ->label('Tolak Terpilih')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->form([
                Textarea::make('rejection_reason')
                    ->label('Alasan Penolakan')
                    ->placeholder('Masukkan alasan penolakan untuk semua anggota terpilih...')
                    ->required()
                    ->rows(3),
            ])
            ->modalHeading('Tolak Pendaftaran Anggota Terpilih')
            ->modalIcon('heroicon-o-x-circle')
            ->modalSubmitActionLabel('Tolak')
            ->action(function ($records, array $data) {
                $rejectedCount = 0;

                /** @var Collection|\Illuminate\Database\Eloquent\Collection $records */
                foreach ($records as $record) {
                    // Hanya proses anggota yang statusnya pending
                    if ($record->membership_status !== 'pending') {
                        continue;
                    }

                    try {
                        $record->reject($data['rejection_reason'], Auth::id());
                        $rejectedCount++;
                    } catch (\Exception $e) {
                        // Log error tapi lanjutkan ke record berikutnya
                        Log::error("Gagal reject anggota {$record->id}: ".$e->getMessage());
                    }
                }

                if ($rejectedCount > 0) {
                    Notification::make()
                        ->title("{$rejectedCount} anggota berhasil ditolak")
                        ->danger()
                        ->body('Alasan: '.$data['rejection_reason'])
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
