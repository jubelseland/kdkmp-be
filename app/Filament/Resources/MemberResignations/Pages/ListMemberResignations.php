<?php

namespace App\Filament\Resources\MemberResignations\Pages;

use App\Filament\Resources\MemberResignations\MemberResignationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMemberResignations extends ListRecords
{
    protected static string $resource = MemberResignationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat Pengajuan Pengunduran Diri')
                ->icon('heroicon-o-plus-circle')
                ->url(fn (): string => MemberResignationResource::getUrl('create')),
        ];
    }
}
