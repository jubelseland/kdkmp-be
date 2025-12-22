<?php

namespace App\Filament\Resources\CourierEducationContents\Pages;

use App\Filament\Resources\CourierEducationContents\CourierEducationContentResource;
use App\Models\CourierEducationContent;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCourierEducationContent extends EditRecord
{
    protected static string $resource = CourierEducationContentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->getRecord();

        // Set published_at jika status berubah menjadi published dan belum ada published_at
        if (
            isset($data['status']) &&
            $data['status'] === CourierEducationContent::STATUS_PUBLISHED &&
            !$record->published_at
        ) {
            $data['published_at'] = now();
        }

        // Clear published_at jika status bukan published
        if (isset($data['status']) && $data['status'] !== CourierEducationContent::STATUS_PUBLISHED) {
            // Tidak perlu clear published_at, biarkan tetap ada untuk tracking
            // $data['published_at'] = null;
        }

        return $data;
    }
}
