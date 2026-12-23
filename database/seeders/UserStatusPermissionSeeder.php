<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Services\UserStatusService;
use Illuminate\Database\Seeder;

/**
 * Izin menyetujui / menolak akun pengguna. Diberikan ke Ketua, Wakil Ketua Bidang Anggota, dan Sekretaris.
 * Cakupan akun yang boleh diubah tetap ditentukan UserStatusService (Ketua semua kecuali sesama Ketua,
 * dua peran lain hanya akun anggota dan kurir), bukan oleh izin ini saja.
 */
class UserStatusPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [UserStatusService::PERMISSION_APPROVE, UserStatusService::PERMISSION_REJECT];

        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (['Ketua', 'Wakil Ketua Bidang Anggota', 'Sekretaris'] as $roleName) {
            $role = Role::catalog()->where('name', $roleName)->first();

            if ($role) {
                $role->givePermissionTo($permissions);
            }
        }
    }
}
