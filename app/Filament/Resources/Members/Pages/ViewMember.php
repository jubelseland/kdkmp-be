<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\Actions\ApproveMemberAction;
use App\Filament\Resources\Members\Actions\GrantManagerAccessAction;
use App\Filament\Resources\Members\Actions\RejectMemberAction;
use App\Filament\Resources\Members\MemberResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewMember extends ViewRecord
{
    protected static string $resource = MemberResource::class;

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
