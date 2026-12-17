<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Filament\Resources\Couriers\CourierResource;
use App\Services\CourierAdminCreateService;
use App\Support\PhoneNumber;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditCourier extends EditRecord
{
    protected static string $resource = CourierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        $userId = $this->data['user']['link_user_id'] ?? null;

        if ($userId && ! $this->record->user_id) {
            app(CourierAdminCreateService::class)->linkExistingUser($this->record, (int) $userId);
        }
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Nomor kurir yang punya akun adalah nomor login, jadi akunnya yang diubah.
        $user = $record->user;
        $phone = PhoneNumber::normalize($data['phone'] ?? null);

        if ($user?->phone && $phone && $phone !== $user->phone) {
            $user->update(['phone' => $phone]);
        }

        return parent::handleRecordUpdate($record, $data);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Load user data if exists
        if ($this->record->user) {
            $data['phone'] = $this->record->user->phone ?? $data['phone'] ?? null;
            $data['user'] = [
                'name' => $this->record->user->name,
                'email' => $this->record->user->email,
            ];
        }

        return $data;
    }
}
