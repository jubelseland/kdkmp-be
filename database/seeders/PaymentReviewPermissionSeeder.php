<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PaymentReviewPermissionSeeder extends Seeder
{
    /**
     * Permission antrean "Pembayaran Perlu Ditinjau". Otomatis diberikan ke role yang sudah boleh
     * mengonfirmasi transaksi simpanan (pengelola keuangan koperasi); role lain via Ops > Roles.
     */
    public function run(): void
    {
        $permissions = [
            'ViewAny:PaymentGatewayCallbackEvent',
            'View:PaymentGatewayCallbackEvent',
            'Update:PaymentGatewayCallbackEvent',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        Role::query()
            ->whereHas('permissions', fn ($query) => $query->where('name', 'Update:SavingTransaction'))
            ->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permissions));
    }
}
