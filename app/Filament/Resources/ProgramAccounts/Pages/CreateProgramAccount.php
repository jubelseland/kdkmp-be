<?php

namespace App\Filament\Resources\ProgramAccounts\Pages;

use App\Filament\Resources\ProgramAccounts\ProgramAccountResource;
use App\Filament\Resources\ProgramAccounts\Schemas\ProgramAccountForm;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;

class CreateProgramAccount extends CreateRecord
{
    protected static string $resource = ProgramAccountResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Auto-generate account_number jika belum ada
        if (empty($data['account_number']) && !empty($data['program_package_id'])) {
            $data['account_number'] = ProgramAccountForm::generateAccountNumber($data['program_package_id']);
        }

        // Set cooperative_id dari Filament tenant
        $data['cooperative_id'] = \Filament\Facades\Filament::getTenant()?->id;

        // Calculate end_date jika belum ada
        if (!empty($data['start_date']) && !empty($data['tenor_months']) && empty($data['end_date'])) {
            $startDate = Carbon::parse($data['start_date']);
            $data['end_date'] = $startDate->copy()->addMonths($data['tenor_months'])->format('Y-m-d');
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $account = $this->getRecord();

        // Generate program obligations untuk setiap bulan
        $startDate = Carbon::parse($account->start_date);
        $monthlyDeposit = $account->monthly_deposit;

        for ($i = 0; $i < $account->tenor_months; $i++) {
            $periodDate = $startDate->copy()->addMonths($i);
            $dueDate = $periodDate->copy()->startOfMonth()->addMonth(); // Jatuh tempo tanggal 1 bulan berikutnya

            ProgramObligation::create([
                'cooperative_id' => $account->cooperative_id,
                'program_account_id' => $account->id,
                'installment_number' => $i + 1, // Angsuran ke-1, ke-2, dst.
                'period_year' => $periodDate->year,
                'period_month' => $periodDate->month,
                'obligated_amount' => $monthlyDeposit,
                'paid_amount' => 0,
                'remaining_amount' => $monthlyDeposit,
                'due_date' => $dueDate,
                'status' => 'pending',
            ]);
        }
    }
}
