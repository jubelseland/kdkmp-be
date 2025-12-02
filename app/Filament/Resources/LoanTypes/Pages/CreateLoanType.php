<?php

namespace App\Filament\Resources\LoanTypes\Pages;

use App\Filament\Resources\LoanTypes\LoanTypeResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateLoanType extends CreateRecord
{
    protected static string $resource = LoanTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Set cooperative_id dari Filament tenant atau user
        $data['cooperative_id'] = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

        return $data;
    }
}
