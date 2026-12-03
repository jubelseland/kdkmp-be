<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Filament\Resources\Cooperatives\Concerns\NormalizesCooperativeCoordinatesForSave;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Schemas\CooperativeForm;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCooperative extends EditRecord
{
    use NormalizesCooperativeCoordinatesForSave;

    protected static string $resource = CooperativeResource::class;

    public function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return CooperativeForm::fillLocationState($data, $this->record);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->normalizeCooperativeCoordinatesForSave($data);
    }
}
