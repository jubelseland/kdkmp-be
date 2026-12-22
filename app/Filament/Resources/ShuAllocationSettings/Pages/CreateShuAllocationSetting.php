<?php

namespace App\Filament\Resources\ShuAllocationSettings\Pages;

use App\Filament\Concerns\ShowsSettingsSubNavigation;
use App\Filament\Resources\ShuAllocationSettings\Pages\Concerns\SavesAllocationPercentages;
use App\Filament\Resources\ShuAllocationSettings\ShuAllocationSettingResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateShuAllocationSetting extends CreateRecord
{
    protected static string $resource = ShuAllocationSettingResource::class;

    use SavesAllocationPercentages;
    use ShowsSettingsSubNavigation;

    public function getTitle(): string
    {
        return 'Buat Aturan SHU';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if ($tenant = Filament::getTenant()) {
            $data['cooperative_id'] = $tenant->getKey();
        }

        return $this->takePercentages($data);
    }

    protected function afterCreate(): void
    {
        $this->savePercentages();
    }
}
