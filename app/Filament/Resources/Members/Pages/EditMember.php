<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\Actions\DeleteMemberAction;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Members\Schemas\MemberEmploymentFields;
use App\Services\Employment\MemberEmploymentService;
use App\Services\MemberUserAccountService;
use App\Support\PhoneNumber;
use BackedEnum;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class EditMember extends EditRecord
{
    protected static string $resource = MemberResource::class;

    /** @var array<string, mixed>|null */
    protected ?array $pendingUserFormData = null;

    /** @var array<string, mixed>|null */
    protected ?array $pendingEmploymentData = null;

    /** Setelah disimpan, tampilkan halaman Lihat anggota yang baru diubah. */
    public function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }

    /** Form menjadi tab pertama, berdampingan dengan tab Alamat Pengiriman (relation manager). */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Data Anggota';
    }

    public function getContentTabIcon(): string|BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedIdentification;
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteMemberAction::make(),
            DeleteMemberAction::force(),
            RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if ($this->record->user) {
            $data['phone'] = $this->record->user->phone ?? $data['phone'] ?? null;
            $data['user'] = [
                'name' => $this->record->user->name,
                'email' => $this->record->user->email,
            ];
        }

        $data['employment'] = MemberEmploymentFields::formState($this->record);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->pendingUserFormData = $data['user'] ?? null;
        $this->pendingEmploymentData = $data['employment'] ?? null;
        unset($data['user'], $data['employment']);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // Nomor anggota yang punya akun adalah nomor login, jadi akunnya yang diubah.
        $user = $record->user;
        $phone = PhoneNumber::normalize($data['phone'] ?? null);

        if ($user?->phone && $phone && $phone !== $user->phone) {
            $user->update(['phone' => $phone]);
        }

        $member = parent::handleRecordUpdate($record, $data);

        app(MemberUserAccountService::class)->sync($member, $this->pendingUserFormData);
        $this->pendingUserFormData = null;

        app(MemberEmploymentService::class)->save($member, $this->pendingEmploymentData);
        $this->pendingEmploymentData = null;

        return $member->refresh();
    }
}
