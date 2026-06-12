<?php

namespace App\Filament\Superadmin\Resources\SimkopdesOutboxes\Pages;

use App\Filament\Superadmin\Resources\SimkopdesOutboxes\SimkopdesOutboxResource;
use App\Models\Cooperative;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListSimkopdesOutboxes extends ListRecords
{
    protected static string $resource = SimkopdesOutboxResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('processPending')
                ->label('Proses antrian menunggu')
                ->icon('heroicon-o-play')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Proses antrian SIMKOPDES')
                ->modalDescription('Mengirim semua item berstatus menunggu ke queue worker (maks. 100 item).')
                ->action(function (SimkopdesOutboxService $outboxService): void {
                    if (! (bool) config('simkopdes.enabled')) {
                        Notification::make()
                            ->title('Integrasi SIMKOPDES nonaktif')
                            ->body('Set SIMKOPDES_ENABLED=true di .env')
                            ->warning()
                            ->send();

                        return;
                    }

                    $count = $outboxService->dispatchPending();

                    Notification::make()
                        ->title("{$count} antrian dikirim ke worker")
                        ->success()
                        ->send();
                }),
            Action::make('syncCooperative')
                ->label('Sync koperasi')
                ->icon('heroicon-o-cloud-arrow-down')
                ->color('primary')
                ->form([
                    Select::make('cooperative_id')
                        ->label('Koperasi')
                        ->options(
                            Cooperative::query()
                                ->whereNotNull('nik')
                                ->where('nik', '!=', '')
                                ->orderBy('name')
                                ->pluck('name', 'id')
                        )
                        ->searchable()
                        ->preload()
                        ->required()
                        ->helperText('Hanya koperasi yang memiliki NIKOP.'),
                ])
                ->action(function (array $data, SimkopdesOutboxService $outboxService): void {
                    if (! (bool) config('simkopdes.enabled')) {
                        Notification::make()
                            ->title('Integrasi SIMKOPDES nonaktif')
                            ->body('Set SIMKOPDES_ENABLED=true di .env')
                            ->warning()
                            ->send();

                        return;
                    }

                    $cooperative = Cooperative::query()->find($data['cooperative_id']);
                    if (! $cooperative) {
                        Notification::make()
                            ->title('Koperasi tidak ditemukan')
                            ->danger()
                            ->send();

                        return;
                    }

                    $outbox = $outboxService->enqueueCooperativeSync($cooperative);
                    if (! $outbox) {
                        Notification::make()
                            ->title('Sync gagal diantrekan')
                            ->body('Pastikan koperasi memiliki NIKOP.')
                            ->warning()
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->title('Sync koperasi diantrekan')
                        ->body("NIKOP: {$cooperative->nik}")
                        ->success()
                        ->send();
                }),
        ];
    }
}
