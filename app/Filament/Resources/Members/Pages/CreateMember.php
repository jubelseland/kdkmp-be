<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\MemberResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CreateMember extends CreateRecord
{
    protected static string $resource = MemberResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Auto-assign cooperative_id berdasarkan user yang login
        if (Auth::check() && Auth::user()?->cooperative_id) {
            $data['cooperative_id'] = Auth::user()->cooperative_id;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function handleRecordCreation(array $data): \Illuminate\Database\Eloquent\Model
    {
        return DB::transaction(function () use ($data) {
            // Create member first
            $member = parent::handleRecordCreation($data);

            // Handle user creation if data provided
            if (!empty($data['user']['email']) && !empty($data['user']['name']) && !empty($data['user']['password'])) {
                $user = \App\Models\User::create([
                    'name' => $data['user']['name'],
                    'email' => $data['user']['email'],
                    'password' => Hash::make($data['user']['password']),
                    'cooperative_id' => $member->cooperative_id,
                ]);

                // Update member with user_id
                $member->update(['user_id' => $user->id]);
            }

            return $member;
        });
    }
}
