<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\SavingType;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class BulkApproveMemberAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('bulk_approve')
            ->authorize(fn (): bool => Auth::user()?->can('Update:Member') ?? false)
            ->label('Setujui Terpilih')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Setujui Pendaftaran Anggota Terpilih')
            ->modalDescription('Apakah Anda yakin ingin menyetujui semua anggota yang dipilih? Rekening simpanan akan dibuat otomatis untuk setiap anggota.')
            ->modalSubmitActionLabel('Setujui')
            ->action(function ($records) {
                // Validasi: Pastikan ada jenis simpanan yang aktif
                $firstRecord = $records->first();
                if (! $firstRecord) {
                    Notification::make()
                        ->title('Tidak ada anggota yang dipilih')
                        ->warning()
                        ->send();

                    return;
                }

                $cooperativeId = $firstRecord->cooperative_id;

                // Cek apakah ada jenis simpanan aktif
                $activeSavingTypes = SavingType::where('cooperative_id', $cooperativeId)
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
                    'sukarela' => 'Simpanan Sukarela',
                ];

                $missingSavingTypes = [];

                foreach ($requiredSavingTypes as $keyword => $label) {
                    $exists = $activeSavingTypes->contains(function ($savingType) use ($keyword) {
                        return stripos($savingType->name, $keyword) !== false;
                    });

                    if (! $exists) {
                        $missingSavingTypes[] = $label;
                    }
                }

                if (! empty($missingSavingTypes)) {
                    $missingList = implode(', ', $missingSavingTypes);
                    Notification::make()
                        ->title('Tidak dapat menyetujui anggota')
                        ->body("Jenis simpanan berikut belum dikonfigurasi: {$missingList}. Silakan buat jenis simpanan tersebut terlebih dahulu.")
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                $approvedCount = 0;
                $failedCount = 0;
                $errorMessages = [];

                /** @var Collection|\Illuminate\Database\Eloquent\Collection $records */
                foreach ($records as $record) {
                    // Hanya proses anggota yang statusnya pending
                    if ($record->membership_status !== 'pending') {
                        continue;
                    }

                    try {
                        $record->approve(Auth::id());
                        $approvedCount++;
                    } catch (\Exception $e) {
                        $failedCount++;
                        $errorMessages[] = "Anggota {$record->full_name}: ".$e->getMessage();
                        // Log error tapi lanjutkan ke record berikutnya
                        Log::error("Gagal approve anggota {$record->id}: ".$e->getMessage());
                    }
                }

                if ($approvedCount > 0) {
                    Notification::make()
                        ->title("{$approvedCount} anggota berhasil disetujui")
                        ->body('Rekening simpanan telah dibuat otomatis untuk setiap anggota')
                        ->success()
                        ->send();
                }

                if ($failedCount > 0) {
                    Notification::make()
                        ->title("{$failedCount} anggota gagal disetujui")
                        ->body(implode("\n", array_slice($errorMessages, 0, 3)).($failedCount > 3 ? "\n... dan ".($failedCount - 3).' error lainnya' : ''))
                        ->danger()
                        ->persistent()
                        ->send();
                }

                if ($approvedCount === 0 && $failedCount === 0) {
                    Notification::make()
                        ->title('Tidak ada anggota pending yang diproses')
                        ->body('Semua anggota yang dipilih sudah memiliki status selain pending')
                        ->warning()
                        ->send();
                }
            });
    }
}
