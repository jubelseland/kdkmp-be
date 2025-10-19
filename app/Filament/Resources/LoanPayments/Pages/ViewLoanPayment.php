<?php

namespace App\Filament\Resources\LoanPayments\Pages;

use App\Filament\Resources\LoanPayments\Actions\ApprovePaymentAction;
use App\Filament\Resources\LoanPayments\Actions\RejectPaymentAction;
use App\Filament\Resources\LoanPayments\LoanPaymentResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewLoanPayment extends ViewRecord
{
  protected static string $resource = LoanPaymentResource::class;

  protected function getHeaderActions(): array
  {
    return [
      ApprovePaymentAction::make(),
      RejectPaymentAction::make(),
    ];
  }
}
