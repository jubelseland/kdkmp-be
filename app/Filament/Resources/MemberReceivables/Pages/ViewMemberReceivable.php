<?php

namespace App\Filament\Resources\MemberReceivables\Pages;

use App\Filament\Resources\MemberReceivables\Actions\WriteOffReceivableAction;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use Filament\Resources\Pages\ViewRecord;

class ViewMemberReceivable extends ViewRecord
{
    protected static string $resource = MemberReceivableResource::class;

    protected function getHeaderActions(): array
    {
        return [
            WriteOffReceivableAction::make(),
        ];
    }
}
