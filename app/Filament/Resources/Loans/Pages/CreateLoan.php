<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Exceptions\LoanOperationException;
use App\Filament\Resources\Loans\LoanResource;
use App\Helpers\NumberGenerator;
use App\Models\LoanType;
use App\Models\Member;
use App\Services\LoanApplicationService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;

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

        // Plafon berbasis simpanan berlaku sama seperti pengajuan lewat aplikasi anggota.
        $member = Member::find($data['member_id'] ?? null);
        $loanType = LoanType::find($data['loan_type_id'] ?? null);

        if ($member !== null && $loanType !== null) {
            try {
                app(LoanApplicationService::class)->assertWithinSavingsLimit($member, (float) $data['amount'], $loanType);
            } catch (LoanOperationException $e) {
                Notification::make()
                    ->title('Pengajuan melebihi plafon')
                    ->body($e->getMessage())
                    ->danger()
                    ->send();

                throw new Halt;
            }
        }

        return $data;
    }
}
