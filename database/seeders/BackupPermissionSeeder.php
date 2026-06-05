<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class BackupPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'create-backup',
            'download-backup',
            'delete-backup',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $role = Role::query()->where('name', 'super_admin')->where('guard_name', 'web')->first();

        if ($role !== null) {
            $role->givePermissionTo($permissions);
        }
    }
}
