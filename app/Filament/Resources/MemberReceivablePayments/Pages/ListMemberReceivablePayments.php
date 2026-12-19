<?php

namespace App\Filament\Resources\MemberReceivablePayments\Pages;

use App\Filament\Resources\MemberReceivablePayments\MemberReceivablePaymentResource;
use App\Filament\Resources\MemberReceivables\Actions\ReceivePaymentAction;
use App\Filament\Resources\MemberReceivables\MemberCreditNavigation;
use Filament\Resources\Pages\ListRecords;

class ListMemberReceivablePayments extends ListRecords
{
    protected static string $resource = MemberReceivablePaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ReceivePaymentAction::make(),
            ...MemberCreditNavigation::actions(current: 'payments'),
        ];
    }
}
