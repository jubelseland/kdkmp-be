<?php

namespace App\Filament\Resources\PaymentGatewayCallbackEvents\Pages;

use App\Filament\Resources\PaymentGatewayCallbackEvents\Actions\PaymentReviewActions;
use App\Filament\Resources\PaymentGatewayCallbackEvents\PaymentGatewayCallbackEventResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPaymentGatewayCallbackEvent extends ViewRecord
{
    protected static string $resource = PaymentGatewayCallbackEventResource::class;

    protected function getHeaderActions(): array
    {
        return PaymentReviewActions::all();
    }
}
