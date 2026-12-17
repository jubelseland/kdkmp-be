<?php

namespace App\Filament\Resources\SavingTypes\Pages;

use App\Filament\Resources\SavingTypes\Actions\InterestTaxSettingAction;
use App\Filament\Resources\SavingTypes\SavingTypeResource;
use App\Models\SavingType;
use App\Services\SavingTypeService;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ListSavingTypes extends ListRecords
{
    protected static string $resource = SavingTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            InterestTaxSettingAction::make(),
            CreateAction::make()
                ->label('Tambah Jenis Simpanan')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->modalHeading('Tambah Jenis Simpanan')
                ->using(function (array $data): SavingType {
                    $cooperativeId = Filament::getTenant()?->id
                        ?? Auth::user()?->cooperative_id;

                    $result = app(SavingTypeService::class)->createOrRestore($data, (int) $cooperativeId);

                    if ($result->restored) {
                        Notification::make()
                            ->title('Jenis simpanan dipulihkan')
                            ->body("Kode \"{$result->savingType->code}\" pernah dipakai sebelumnya. Data lama telah dipulihkan.")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Jenis simpanan ditambahkan')
                            ->success()
                            ->send();
                    }

                    return $result->savingType;
                })
                ->successNotification(null),
        ];
    }
}
