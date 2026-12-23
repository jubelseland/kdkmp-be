<?php

namespace App\Filament\Resources\MemberReceivables\Pages;

use App\Filament\Resources\MemberReceivables\Actions\WriteOffReceivableAction;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewMemberReceivable extends ViewRecord
{
    protected static string $resource = MemberReceivableResource::class;

    /** Lazy loading dilarang, jadi relasi yang dibaca infolist dimuat sekaligus. */
    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->loadMissing([
            'member',
            'posTransaction',
            'overLimitApprover',
            'cancelledBy',
            'writtenOffBy',
            'allocations.payment',
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            WriteOffReceivableAction::make(),
        ];
    }
}
