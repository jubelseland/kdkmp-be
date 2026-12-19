<?php

namespace App\Filament\Resources\MemberReceivables\Pages;

use App\Filament\Resources\MemberReceivables\Actions\ReceivePaymentAction;
use App\Filament\Resources\MemberReceivables\MemberCreditNavigation;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Filament\Resources\MemberReceivables\Widgets\MemberReceivableOverview;
use Filament\Resources\Pages\ListRecords;

class ListMemberReceivables extends ListRecords
{
    protected static string $resource = MemberReceivableResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ReceivePaymentAction::make(),
            ...MemberCreditNavigation::actions(current: 'index'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            MemberReceivableOverview::class,
        ];
    }
}
