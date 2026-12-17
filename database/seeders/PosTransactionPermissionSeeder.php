<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Policies\PosTransactionPolicy;
use Illuminate\Database\Seeder;

/**
 * Izin proses return transaksi POS untuk pengurus koperasi. Role lain dapat diatur lewat Shield di /ops.
 */
class PosTransactionPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $grants = [
            PosTransactionPolicy::REFUND_PERMISSION => ['Ketua', 'Wakil Ketua Bidang Usaha', 'Sekretaris', 'Bendahara'],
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
