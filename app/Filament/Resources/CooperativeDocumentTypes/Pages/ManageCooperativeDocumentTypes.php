<?php

namespace App\Filament\Resources\CooperativeDocumentTypes\Pages;

use App\Filament\Resources\CooperativeDocumentTypes\CooperativeDocumentTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCooperativeDocumentTypes extends ManageRecords
{
    protected static string $resource = CooperativeDocumentTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Jenis Dokumen')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Tambah Jenis Dokumen'),
        ];
    }
}
