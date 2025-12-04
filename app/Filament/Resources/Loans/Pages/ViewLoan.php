<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\Actions\ApproveLoanAction;
use App\Filament\Resources\Loans\Actions\RejectLoanAction;
use App\Filament\Resources\Loans\Actions\DisburseLoanAction;
use App\Filament\Resources\Loans\Actions\CompleteLoanAction;
use App\Filament\Resources\Loans\LoanResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewLoan extends ViewRecord
{
  protected static string $resource = LoanResource::class;

  protected function getHeaderActions(): array
  {
    return [
      ApproveLoanAction::make(),
      RejectLoanAction::make(),
      DisburseLoanAction::make(),
      CompleteLoanAction::make(),
      // EditAction::make(),
      // DeleteAction::make(),
    ];
  }
}
