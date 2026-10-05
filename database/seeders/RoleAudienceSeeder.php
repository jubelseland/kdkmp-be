<?php

namespace Database\Seeders;

use App\Enums\RoleAudience;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleAudienceSeeder extends Seeder
{
    public function run(): void
    {
        $map = [
            'pembina' => RoleAudience::Platform,
            'pimpinan' => RoleAudience::Platform,
            (string) config('filament-shield.super_admin.name', 'super_admin') => RoleAudience::Ops,
        ];

        foreach ($map as $name => $audience) {
            $role = Role::query()->withoutGlobalScopes()->where('name', $name)->first();

            if ($role === null) {
                continue;
            }

            if ($role->audience !== $audience) {
                $role->audience = $audience;
                $role->save();
            }

            if (! $audience->allowsCooperativeVisibility()) {
                $role->cooperatives()->detach();
            }
        }

        Role::query()
            ->withoutGlobalScopes()
            ->whereNotIn('name', array_keys($map))
            ->where(function ($query): void {
                $query->whereNull('audience')
                    ->orWhere('audience', '');
            })
            ->update(['audience' => RoleAudience::Cooperative->value]);
    }
}
