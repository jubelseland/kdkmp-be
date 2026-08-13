<?php

namespace App\Filament\Superadmin\Resources\SimkopdesOutboxes\Pages;

use App\Filament\Superadmin\Resources\SimkopdesOutboxes\SimkopdesOutboxResource;
use App\Models\SimkopdesOutbox;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewSimkopdesOutbox extends ViewRecord
{
    protected static string $resource = SimkopdesOutboxResource::class;

    public function infolist(Schema $schema): Schema
    {
        return SimkopdesOutboxResource::infolist($schema);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retry')
                ->label('Proses ulang')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->record instanceof SimkopdesOutbox && $this->record->status !== 'processing')
                ->action(function (SimkopdesOutboxService $outboxService): void {
                    if (! $this->record instanceof SimkopdesOutbox) {
                        return;
                    }

                    $outboxService->retry($this->record);

                    Notification::make()
                        ->title('Antrian dikirim ulang ke worker')
                        ->success()
                        ->send();
                }),
        ];
    }
}
