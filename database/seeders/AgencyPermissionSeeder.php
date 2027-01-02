<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Izin Data OPD untuk koperasi pegawai:
 *
 * - Lihat           : semua peran pengurus dan pengawas
 * - Tambah dan ubah : Ketua, Wakil Ketua Bidang Anggota, Sekretaris
 * - Hapus           : Ketua
 *
 * Penyesuaian per koperasi dilakukan lewat menu Peran (Shield).
 */
class AgencyPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $managers = ['Ketua', 'Wakil Ketua Bidang Anggota', 'Sekretaris'];
        $viewers = [...$managers, 'Wakil Ketua Bidang Usaha', 'Bendahara', 'Ketua Pengawas', 'Anggota Pengawas'];

        $grants = [
            'ViewAny:Agency' => $viewers,
            'View:Agency' => $viewers,
            'Create:Agency' => $managers,
            'Update:Agency' => $managers,
            'Delete:Agency' => ['Ketua'],
        ];

        foreach ($grants as $permissionName => $roleNames) {
            $permission = Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);

            foreach ($roleNames as $roleName) {
                $role = Role::catalog()->where('name', $roleName)->first();

                if ($role && ! $role->hasPermissionTo($permission)) {
                    $role->givePermissionTo($permission);
                }
            }
        }
    }
}
