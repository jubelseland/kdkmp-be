<?php

namespace App\Filament\Resources\Members\Pages;

use App\Data\MemberStoreResult;
use App\Filament\Resources\Members\MemberResource;
use App\Services\MemberAdminCreateService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateMember extends CreateRecord
{
    protected static string $resource = MemberResource::class;

    private ?MemberStoreResult $result = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['membership_status'] = 'pending';
        $data['cooperative_id'] = $data['cooperative_id']
            ?? Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function handleRecordCreation(array $data): Model
    {
        $cooperativeId = (int) ($data['cooperative_id']
            ?? Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id);

        // Anggota yang ditambahkan pengelola langsung aktif (nomor anggota dan rekening simpanan dibuat).
        $this->result = app(MemberAdminCreateService::class)
            ->createOrRestore($data, $cooperativeId, activate: true, activatedBy: Auth::id());

        return $this->result->member;
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Simpan');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Simpan & tambah lagi');
    }

    protected function getCreatedNotification(): ?Notification
    {
        $result = $this->result;

        if ($result === null || $result->activated) {
            return Notification::make()
                ->title($result?->restored ? 'Anggota dipulihkan' : 'Anggota ditambahkan')
                ->body($result ? "Anggota aktif dengan nomor {$result->member->member_number}. Rekening simpanan sudah dibuat otomatis." : null)
                ->success();
        }

        return Notification::make()
            ->title($result->restored ? 'Anggota dipulihkan' : 'Anggota ditambahkan')
            ->body("Belum diaktifkan: {$result->activationIssue} Anggota menunggu persetujuan.")
            ->warning()
            ->persistent();
    }
}
