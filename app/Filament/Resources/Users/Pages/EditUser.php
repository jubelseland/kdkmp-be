<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Actions\ImpersonateUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\PermissionTeam;
use App\Support\UserDirectory;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            ImpersonateUser::make()->record($this->getRecord()),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Pre-fill cascade values based on cooperative's village_id
        if (isset($data['cooperative_id']) && $data['cooperative_id']) {
            $cooperative = Cooperative::with(['village.district.regency.province'])->find($data['cooperative_id']);

            if ($cooperative && $cooperative->village) {
                $data['province_id'] = $cooperative->village->district->regency->province_id;
                $data['regency_id'] = $cooperative->village->district->regency_id;
                $data['district_id'] = $cooperative->village->district_id;
                $data['village_id'] = $cooperative->village_id;
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $actor = Auth::user();
        $record = $this->getRecord();

        if (! $actor instanceof User || ! $record instanceof User) {
            abort(403);
        }

        return UserDirectory::normalize($actor, $data, $record);
    }

    /**
     * Form menyimpan peran sebelum koperasi yang baru tersimpan, jadi peran disusulkan ke koperasi itu.
     */
    protected function afterSave(): void
    {
        $record = $this->getRecord();

        if ($record instanceof User && $record->wasChanged('cooperative_id')) {
            PermissionTeam::syncUserRoles($record, $record->assignedRoles()->allRelatedIds()->all());
        }
    }
}
