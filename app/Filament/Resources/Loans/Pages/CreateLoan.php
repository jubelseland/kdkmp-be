<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Helpers\NumberGenerator;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateLoan extends CreateRecord
{
    protected static string $resource = LoanResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Pengajuan Pinjaman';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Generate loan number di backend untuk menghindari duplikasi
        // Format: LOAN{YYYYMMDD}{RANDOM4}
        $cooperativeId = Filament::getTenant()->id;
        $data['loan_number'] = NumberGenerator::generateLoanNumber((int) $cooperativeId);

        return $data;
    }
}
