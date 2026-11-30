<?php

namespace App\Filament\Resources\FixedAssets\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Models\FixedAsset;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditFixedAsset extends EditRecord
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = FixedAssetResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var FixedAsset $record */
        $record = $this->getRecord();

        if (! $record->financialFieldsAreLocked()) {
            return $data;
        }

        foreach (FixedAsset::ACCOUNTING_LOCKED_ATTRIBUTES as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $record->getOriginal($key);
            }
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (FixedAsset $record): bool => $record->canBeDeleted()),
            ForceDeleteAction::make()
                ->visible(fn (FixedAsset $record): bool => $record->canBeDeleted()),
            RestoreAction::make(),
        ];
    }
}
