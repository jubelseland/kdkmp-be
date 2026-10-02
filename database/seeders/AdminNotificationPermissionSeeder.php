<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class AdminNotificationPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Pastikan permission-nya ada
        $permission = Permission::firstOrCreate([
            'name' => 'receive_admin_notifications',
            'guard_name' => 'web',
        ]);

        // Daftar role yang boleh menerima notifikasi admin
        // SESUAIKAN dengan nama peran di Filament Shield (contoh: Ketua, Sekretaris)
        $roles = [
            'Ketua',
            'Wakil Ketua Bidang Usaha',
            'Wakil Ketua Bidang Anggota',
            'Sekretaris',
            'Bendahara',
            'Ketua Pengawas',
            'Anggota Pengawas',
        ];

        foreach ($roles as $roleName) {
            $role = Role::catalog()->where('name', $roleName)->first();

            if (! $role) {
                continue;
            }

            // Beri permission ke role
            if (! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }
    }
}
