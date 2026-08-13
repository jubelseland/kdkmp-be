<?php

namespace App\Filament\Resources\SavingTypes\Actions;

use App\Models\SavingType;
use App\Services\SavingAccountBackfillService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;

class BackfillSavingAccountsAction
{
    public static function make(): Action
    {
        return Action::make('backfill_saving_accounts')
            ->label('Buat rekening anggota aktif')
            ->icon('heroicon-o-users')
            ->color('primary')
            ->visible(fn (Model $record): bool => $record instanceof SavingType
                && $record->is_active
                && ! $record->trashed())
            ->requiresConfirmation()
            ->modalHeading('Buat rekening untuk semua anggota aktif')
            ->modalDescription(function (SavingType $record): string {
                $service = app(SavingAccountBackfillService::class);
                $pending = $service->countMembersNeedingAccount($record);
                $total = $service->countActiveMembers($record->cooperative_id);

                return "Akan membuat rekening \"{$record->name}\" untuk {$pending} anggota aktif yang belum memilikinya (dari {$total} anggota aktif). Anggota yang sudah punya rekening jenis ini akan dilewati.";
            })
            ->modalSubmitActionLabel('Buat rekening')
            ->action(function (SavingType $record): void {
                if (! $record->is_active) {
                    Notification::make()
                        ->title('Jenis simpanan tidak aktif')
                        ->body('Aktifkan jenis simpanan terlebih dahulu sebelum membuat rekening massal.')
                        ->warning()
                        ->send();

                    return;
                }

                $result = app(SavingAccountBackfillService::class)->backfill($record);

                if ($result->failed > 0) {
                    $errorPreview = implode('; ', array_slice($result->errors, 0, 3));
                    $more = count($result->errors) > 3 ? ' …' : '';

                    Notification::make()
                        ->title('Backfill selesai dengan kegagalan')
                        ->body("Dibuat: {$result->created}, dilewati: {$result->skipped}, gagal: {$result->failed}. {$errorPreview}{$more}")
                        ->warning()
                        ->persistent()
                        ->send();

                    return;
                }

                if ($result->created === 0) {
                    Notification::make()
                        ->title('Tidak ada rekening baru')
                        ->body("Semua anggota aktif ({$result->skipped}) sudah memiliki rekening \"{$record->name}\".")
                        ->info()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Rekening berhasil dibuat')
                    ->body("Dibuat: {$result->created} rekening, dilewati: {$result->skipped} (sudah ada).")
                    ->success()
                    ->send();
            });
    }
}
