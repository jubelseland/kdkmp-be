<?php

namespace App\Filament\Resources\CourierEducationContents\Pages;

use App\Filament\Resources\CourierEducationContents\CourierEducationContentResource;
use App\Models\CourierEducationContent;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateCourierEducationContent extends CreateRecord
{
    protected static string $resource = CourierEducationContentResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Set cooperative_id dari Filament tenant
        $data['cooperative_id'] = Filament::getTenant()?->id;

        // Set author_id dari user yang sedang login
        $data['author_id'] = Filament::auth()->user()?->id;

        // Set published_at jika status published
        if (isset($data['status']) && $data['status'] === CourierEducationContent::STATUS_PUBLISHED) {
            $data['published_at'] = now();
        }

        return $data;
    }
}
