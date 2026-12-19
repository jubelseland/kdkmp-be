<?php

namespace App\Filament\Resources\LoanTypes\Pages;

use App\Filament\Resources\LoanTypes\LoanTypeResource;
use App\Services\LoanTypeService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateLoanType extends CreateRecord
{
    protected static string $resource = LoanTypeResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Tambah Jenis Pinjaman';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Set cooperative_id dari Filament tenant atau user
        $data['cooperative_id'] = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

        return $data;
    }

    /**
     * Kode yang pernah dipakai (sudah dihapus) dipulihkan dengan pengaturan baru, bukan membuat duplikat.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $result = app(LoanTypeService::class)->createOrRestore($data, (int) $data['cooperative_id']);

        if ($result->restored) {
            Notification::make()
                ->title('Jenis pinjaman dipulihkan')
                ->body("Kode \"{$result->loanType->code}\" pernah dipakai sebelumnya. Data lama telah dipulihkan dengan pengaturan baru.")
                ->success()
                ->send();
        }

        return $result->loanType;
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Jenis pinjaman ditambahkan';
    }
}
