<?php

namespace App\Filament\Resources\ShuAllocationSettings\Pages;

use App\Filament\Resources\ShuAllocationSettings\ShuAllocationSettingResource;
use App\Models\ShuAllocationSetting;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;

class ListShuAllocationSettings extends ListRecords
{
    protected static string $resource = ShuAllocationSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat Pengaturan')
                ->icon('heroicon-o-cog-6-tooth')
                ->createAnother(false)
                ->visible(fn() => !$this->hasExistingSetting()),
        ];
    }

    protected function hasExistingSetting(): bool
    {
        $cooperativeId = Filament::getTenant()?->id;
        if (!$cooperativeId) {
            return false;
        }

        return ShuAllocationSetting::where('cooperative_id', $cooperativeId)->exists();
    }
}
