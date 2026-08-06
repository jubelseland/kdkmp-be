<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\MemberResource;
use App\Models\Member;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CreateMember extends CreateRecord
{
    protected static string $resource = MemberResource::class;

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
        return DB::transaction(function () use ($data) {
            $cooperativeId = $data['cooperative_id']
                ?? Filament::getTenant()?->id
                ?? Auth::user()?->cooperative_id;
            $nik = $data['nik'] ?? null;

            $member = null;

            if ($cooperativeId && $nik) {
                $data['cooperative_id'] = $cooperativeId;

                $active = Member::query()
                    ->where('cooperative_id', $cooperativeId)
                    ->where('nik', $nik)
                    ->first();

                if ($active) {
                    throw ValidationException::withMessages([
                        'nik' => 'NIK sudah digunakan di koperasi ini.',
                    ]);
                }

                $trashed = Member::onlyTrashed()
                    ->where('cooperative_id', $cooperativeId)
                    ->where('nik', $nik)
                    ->first();

                if ($trashed) {
                    $trashed->restore();
                    $trashed->update([
                        ...collect($data)->except(['user', 'id'])->all(),
                        'membership_status' => 'pending',
                    ]);
                    $member = $trashed->refresh();
                }
            }

            $member ??= parent::handleRecordCreation($data);

            if (! empty($data['user']['email']) && ! empty($data['user']['name']) && ! empty($data['user']['password'])) {
                $email = $data['user']['email'];

                $activeUser = User::query()->where('email', $email)->first();
                if ($activeUser) {
                    throw ValidationException::withMessages([
                        'user.email' => 'Email sudah digunakan.',
                    ]);
                }

                $trashedUser = User::onlyTrashed()->where('email', $email)->first();
                if ($trashedUser) {
                    $trashedUser->restore();
                    $trashedUser->update([
                        'name' => $data['user']['name'],
                        'password' => Hash::make($data['user']['password']),
                        'cooperative_id' => $member->cooperative_id,
                    ]);
                    $user = $trashedUser;
                } else {
                    $user = User::create([
                        'name' => $data['user']['name'],
                        'email' => $email,
                        'password' => Hash::make($data['user']['password']),
                        'cooperative_id' => $member->cooperative_id,
                    ]);
                }

                $member->update(['user_id' => $user->id]);
            }

            return $member;
        });
    }
}
