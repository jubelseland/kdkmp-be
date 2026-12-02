<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\Actions\ApproveMemberAction;
use App\Filament\Resources\Members\Actions\GrantManagerAccessAction;
use App\Filament\Resources\Members\Actions\RejectMemberAction;
use App\Filament\Resources\Members\MemberResource;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewMember extends ViewRecord
{
    protected static string $resource = MemberResource::class;

    /** Detail menjadi tab pertama, berdampingan dengan tab Alamat Pengiriman (relation manager). */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Data Anggota';
    }

    public function getContentTabIcon(): string|BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedIdentification;
    }

    protected function getHeaderActions(): array
    {
        return [
            GrantManagerAccessAction::make(),
            ApproveMemberAction::make(),
            RejectMemberAction::make(),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }
}
