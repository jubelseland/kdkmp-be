<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Services\Consignment\ConsignmentAccess;
use Illuminate\Database\Seeder;

/**
 * Izin titipan anggota (konsinyasi) sesuai bagian Hak akses di PRD. Koperasi tidak punya peran bernama "Kasir"
 * atau "Pengurus toko", jadi dipetakan ke peran pengurus yang ada, sama seperti belanja kredit anggota:
 *
 * - Terima, hitung sisa, retur : Ketua, Wakil Ketua Bidang Usaha, Wakil Ketua Bidang Anggota, Sekretaris
 * - Atur harga dan komisi      : Ketua, Wakil Ketua Bidang Usaha
 * - Bayar dan batalkan         : Bendahara
 * - Laporan                    : Ketua, Wakil Ketua Bidang Usaha, Bendahara, Ketua Pengawas, Anggota Pengawas
 *
 * Penyesuaian per koperasi dilakukan lewat menu Peran (Shield).
 */
class ConsignmentPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $cashiers = ['Ketua', 'Wakil Ketua Bidang Usaha', 'Wakil Ketua Bidang Anggota', 'Sekretaris'];
        $storeManagers = ['Ketua', 'Wakil Ketua Bidang Usaha'];

        $grants = [
            ConsignmentAccess::PERMISSION_RECEIVE => $cashiers,
            ConsignmentAccess::PERMISSION_RETURN => $cashiers,
            ConsignmentAccess::PERMISSION_MANAGE_TERMS => $storeManagers,
            ConsignmentAccess::PERMISSION_SETTLE => ['Bendahara'],
            ConsignmentAccess::PERMISSION_CANCEL_SETTLEMENT => ['Bendahara'],
            ConsignmentAccess::PERMISSION_VIEW_REPORT => [...$storeManagers, 'Bendahara', 'Ketua Pengawas', 'Anggota Pengawas'],
        ];

        foreach ($grants as $permissionName => $roleNames) {
            $permission = Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);

            foreach ($roleNames as $roleName) {
                $role = Role::catalog()->where('name', $roleName)->first();

                if ($role && ! $role->hasPermissionTo($permission)) {
                    $role->givePermissionTo($permission);
                }
            }
        }
    }
}
