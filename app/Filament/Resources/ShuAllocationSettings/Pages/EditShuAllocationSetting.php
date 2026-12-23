<?php

namespace App\Filament\Resources\ShuAllocationSettings\Pages;

use App\Filament\Concerns\ShowsSettingsSubNavigation;
use App\Filament\Resources\ShuAllocationSettings\Pages\Concerns\SavesAllocationPercentages;
use App\Filament\Resources\ShuAllocationSettings\ShuAllocationSettingResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditShuAllocationSetting extends EditRecord
{
    use SavesAllocationPercentages;
    use ShowsSettingsSubNavigation;

    protected static string $resource = ShuAllocationSettingResource::class;

    public function getTitle(): string
    {
        return 'Aturan SHU';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['allocations'] = $this->getRecord()->items()
            ->where('is_active', true)
            ->pluck('percentage', 'shu_allocation_type_id')
            ->map(fn ($percentage): float => (float) $percentage)
            ->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->takePercentages($data);
    }

    protected function afterSave(): void
    {
        $this->savePercentages();
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
