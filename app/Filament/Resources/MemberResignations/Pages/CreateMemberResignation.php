<?php

namespace App\Filament\Resources\MemberResignations\Pages;

use App\Filament\Resources\MemberResignations\MemberResignationResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMemberResignation extends CreateRecord
{
    protected static string $resource = MemberResignationResource::class;

    public function getTitle(): string
    {
        return 'Pengajuan Pengunduran Diri';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Set default status
        if (empty($data['status'])) {
            $data['status'] = 'pending';
        }

        // Set request_date jika belum ada
        if (empty($data['request_date'])) {
            $data['request_date'] = now();
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
