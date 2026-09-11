<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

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

        $role = Role::catalog()->where('name', 'super_admin')->where('guard_name', 'web')->first();

        if ($role !== null) {
            $role->givePermissionTo($permissions);
        }
    }
}
