<?php

namespace App\Filament\Resources\SavingAccounts\Pages;

use App\Filament\Resources\SavingAccounts\SavingAccountResource;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Support\SavingAccountAvailability;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateSavingAccount extends CreateRecord
{
    protected static string $resource = SavingAccountResource::class;

    protected function handleRecordCreation(array $data): SavingAccount
    {
        $member = Member::query()->findOrFail($data['member_id']);
        $savingType = SavingType::query()->findOrFail($data['saving_type_id']);

        if (! $savingType->is_active) {
            throw ValidationException::withMessages([
                'saving_type_id' => 'Jenis simpanan tidak aktif.',
            ]);
        }

        if ($member->cooperative_id !== $savingType->cooperative_id) {
            throw ValidationException::withMessages([
                'saving_type_id' => 'Jenis simpanan tidak termasuk koperasi anggota ini.',
            ]);
        }

        if (SavingAccountAvailability::memberHasAccount($member->id, $savingType->id)) {
            throw ValidationException::withMessages([
                'saving_type_id' => 'Anggota sudah memiliki rekening untuk jenis simpanan ini.',
            ]);
        }

        return $member->createSavingAccount($savingType);
    }
}
