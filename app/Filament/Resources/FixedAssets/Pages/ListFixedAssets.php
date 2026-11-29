<?php

namespace App\Filament\Resources\FixedAssets\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Services\DepreciationService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Throwable;

class ListFixedAssets extends ListRecords
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = FixedAssetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncDepreciationCatchUp')
                ->label('Sinkronkan penyusutan')
                ->icon('heroicon-o-arrow-path')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Sinkronkan penyusutan')
                ->modalDescription(
                    'Untuk semua aset aktif koperasi ini: sistem memproses penyusutan bulan-per-bulan mulai bulan pertama setelah tanggal pembelian sampai bulan kalender berjalan. Periode yang sudah punya riwayat akan dilewati (tidak duplikat). Periode yang tidak memenuhi syarat (misalnya sudah habis disusutkan) juga dilewati.'
                )
                ->modalSubmitActionLabel('Jalankan sinkronisasi')
                ->action(function (): void {
                    try {
                        $cooperativeId = filament()->getTenant()?->getKey();
                        if (! is_numeric($cooperativeId)) {
                            Notification::make()
                                ->title('Koperasi tidak ditemukan')
                                ->body('Pilih koperasi (tenant) terlebih dahulu.')
                                ->danger()
                                ->send();

                            return;
                        }

                        $result = DepreciationService::syncDepreciationCatchUpToCurrentMonth((int) $cooperativeId);

                        $this->sendDepreciationResultNotification($result, 'Sinkron hingga '.now()->translatedFormat('F Y'));
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()
                            ->title('Gagal menyinkronkan penyusutan')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                })
                ->visible(fn (): bool => Filament::auth()->user()?->can('Update:FixedAsset') ?? false),
            CreateAction::make()
                ->label('Tambah Aset Tetap')
                ->icon('heroicon-o-plus-circle'),
        ];
    }

    /**
     * @param  array{processed: int, skipped: int, errors: int}  $result
     */
    private function sendDepreciationResultNotification(array $result, string $contextLabel): void
    {
        $body = sprintf(
            '%s — entri baru: %d, dilewati: %d, bermasalah: %d.',
            $contextLabel,
            $result['processed'],
            $result['skipped'],
            $result['errors']
        );

        $notification = Notification::make()
            ->title('Sinkron penyusutan selesai')
            ->body($body);

        if ($result['errors'] > 0) {
            $notification->warning();
        } else {
            $notification->success();
        }

        $notification->send();
    }
}
