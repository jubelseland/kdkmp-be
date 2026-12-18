<?php

namespace App\Filament\Resources\MemberResignations\Pages;

use App\Exceptions\MemberResignationOperationException;
use App\Filament\Resources\MemberResignations\MemberResignationResource;
use App\Models\Member;
use App\Services\MemberResignationService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateMemberResignation extends CreateRecord
{
    protected static string $resource = MemberResignationResource::class;

    public function getTitle(): string
    {
        return 'Pengajuan Pengunduran Diri';
    }

    protected function beforeCreate(): void
    {
        $member = Member::query()->find($this->data['member_id'] ?? null);

        if (! $member) {
            return;
        }

        try {
            app(MemberResignationService::class)->assertCanRequest($member);
        } catch (MemberResignationOperationException $exception) {
            Notification::make()
                ->title('Pengajuan belum dapat dibuat')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            $this->halt();
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['cooperative_id'] = $data['cooperative_id']
            ?? Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id;

        if (empty($data['status'])) {
            $data['status'] = 'pending';
        }

        if (empty($data['request_date'])) {
            $data['request_date'] = now();
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
