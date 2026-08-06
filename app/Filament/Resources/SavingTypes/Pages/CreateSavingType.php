<?php

namespace App\Filament\Resources\SavingTypes\Pages;

use App\Filament\Resources\SavingTypes\SavingTypeResource;
use App\Models\SavingType;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateSavingType extends CreateRecord
{
    protected static string $resource = SavingTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Buat Jenis Simpanan Baru';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['cooperative_id'] = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $cooperativeId = $data['cooperative_id'];
        $code = $data['code'];

        return DB::transaction(function () use ($data, $cooperativeId, $code) {
            $activeRecord = SavingType::query()
                ->where('cooperative_id', $cooperativeId)
                ->where('code', $code)
                ->first();

            if ($activeRecord) {
                throw ValidationException::withMessages([
                    'code' => 'Kode Jenis Simpanan sudah digunakan di koperasi ini.',
                ]);
            }

            $softDeletedRecord = SavingType::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('code', $code)
                ->whereNotNull('deleted_at')
                ->first();

            if ($softDeletedRecord) {
                $softDeletedRecord->restore();

                $softDeletedRecord->update([
                    'name' => $data['name'],
                    'minimum_amount' => $data['minimum_amount'],
                    'is_mandatory' => $data['is_mandatory'] ?? false,
                    'is_withdrawable' => $data['is_withdrawable'] ?? true,
                    'is_auto_generate_monthly' => $data['is_auto_generate_monthly'] ?? false,
                    'monthly_due_date' => $data['monthly_due_date'] ?? null,
                    'description' => $data['description'] ?? null,
                    'is_active' => true,
                ]);

                return $softDeletedRecord->refresh();
            }

            return SavingType::create($data);
        });
    }
}
