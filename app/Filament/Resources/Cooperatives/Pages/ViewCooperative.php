<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\User;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

class ViewCooperative extends ViewRecord
{
    protected static string $resource = CooperativeResource::class;

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Profil';
    }

    public function getContentTabIcon(): string|\BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedBuildingOffice2;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncSimkopdes')
                ->label('Sync SIMKOPDES')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('primary')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->canSyncSimkopdes())
                ->action(function (SimkopdesOutboxService $outboxService): void {
                    if (! $this->record->nik) {
                        Notification::make()
                            ->title('NIKOP belum diisi')
                            ->warning()
                            ->send();

                        return;
                    }

                    $outboxService->enqueueCooperativeSync($this->record);

                    Notification::make()
                        ->title('Sync diantrekan')
                        ->body('Data koperasi akan diperbarui dari pusat setelah job selesai.')
                        ->success()
                        ->send();
                }),
            EditAction::make(),
        ];
    }

    private function canSyncSimkopdes(): bool
    {
        if (! (bool) config('simkopdes.enabled')) {
            return false;
        }

        $user = Auth::user();

        return $user instanceof User
            && $user->isSuperAdmin()
            && filled($this->record->nik);
    }
}
