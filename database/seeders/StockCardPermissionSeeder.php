<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Policies\ProductPolicy;
use Illuminate\Database\Seeder;

class StockCardPermissionSeeder extends Seeder
{
    /**
     * Kartu stok dilihat pengurus usaha dan petugas toko. Ops tetap bisa mengubahnya lewat Shield di /ops.
     */
    public function run(): void
    {
        $grants = [
            ProductPolicy::VIEW_STOCK_CARD_PERMISSION => ['Ketua', 'Wakil Ketua Bidang Usaha', 'Bendahara', 'Kasir'],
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
