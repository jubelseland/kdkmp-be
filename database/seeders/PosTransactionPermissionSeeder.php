<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Policies\PosTransactionPolicy;
use Illuminate\Database\Seeder;

class PosTransactionPermissionSeeder extends Seeder
{
    /**
     * Return transaksi kasir hanya untuk pengurus yang memegang uang toko.
     * Ops tetap bisa menambah/mengurangi lewat Shield di /ops.
     */
    public function run(): void
    {
        $permission = Permission::firstOrCreate([
            'name' => PosTransactionPolicy::REFUND_PERMISSION,
            'guard_name' => 'web',
        ]);

        foreach (['Ketua', 'Wakil Ketua Bidang Usaha', 'Bendahara'] as $roleName) {
            $role = Role::catalog()->where('name', $roleName)->first();

            if ($role && ! $role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }
    }
}
