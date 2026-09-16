<?php

namespace Database\Seeders;

use App\Filament\Pages\Pos;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PosPagePermissionSeeder extends Seeder
{
    /**
     * Permission halaman Display Kasir + assign ke role operasional koperasi.
     * Ops tetap bisa menambah/mengurangi lewat Shield di /ops.
     */
    public function run(): void
    {
        $permission = Permission::firstOrCreate([
            'name' => Pos::SHIELD_PERMISSION,
            'guard_name' => 'web',
        ]);

        $roles = [
            'Ketua',
            'Wakil Ketua Bidang Usaha',
            'Wakil Ketua Bidang Anggota',
            'Sekretaris',
            'Bendahara',
        ];

        foreach ($roles as $roleName) {
            $role = Role::catalog()->where('name', $roleName)->first();

            if (! $role) {
                continue;
            }

            if (! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }
    }
}
