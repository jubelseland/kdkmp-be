<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Filament\Resources\Couriers\CourierResource;
use App\Helpers\CourierCodeGenerator;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CreateCourier extends CreateRecord
{
    protected static string $resource = CourierResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Registrasi Mitra';
    }

    protected function handleRecordCreation(array $data): \Illuminate\Database\Eloquent\Model
    {
        return DB::transaction(function () use ($data) {
            // Auto-generate code before creation
            $cooperativeId = \Filament\Facades\Filament::getTenant()?->id;
            if ($cooperativeId && empty($data['code'])) {
                $data['code'] = CourierCodeGenerator::generate($cooperativeId);
            }

            // Create courier first
            $courier = parent::handleRecordCreation($data);

            // Handle user creation if data provided
            if (!empty($data['user']['email']) && !empty($data['user']['name']) && !empty($data['user']['password'])) {
                $user = \App\Models\User::create([
                    'name' => $data['user']['name'],
                    'email' => $data['user']['email'],
                    'password' => Hash::make($data['user']['password']),
                    'cooperative_id' => $courier->cooperative_id,
                ]);

                // Update courier with user_id
                $courier->update(['user_id' => $user->id]);
            }

            return $courier;
        });
    }
}
