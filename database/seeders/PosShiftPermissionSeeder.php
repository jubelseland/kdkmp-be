<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Policies\PosShiftPolicy;
use Illuminate\Database\Seeder;

class PosShiftPermissionSeeder extends Seeder
{
    /**
     * Riwayat shift kasir untuk pengurus; tutup paksa hanya untuk pengurus yang memegang uang toko.
     * Ops tetap bisa menambah/mengurangi lewat Shield di /ops.
     */
    public function run(): void
    {
        $grants = [
            'ViewAny:PosShift' => ['Ketua', 'Wakil Ketua Bidang Usaha', 'Sekretaris', 'Bendahara'],
            'View:PosShift' => ['Ketua', 'Wakil Ketua Bidang Usaha', 'Sekretaris', 'Bendahara'],
            PosShiftPolicy::FORCE_CLOSE_PERMISSION => ['Ketua', 'Wakil Ketua Bidang Usaha', 'Bendahara'],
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
