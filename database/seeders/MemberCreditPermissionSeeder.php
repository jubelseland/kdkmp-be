<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Services\MemberCreditService;
use App\Models\Cooperative;
use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

/**
 * Izin belanja kredit anggota sesuai usulan hak akses PRD. Koperasi tidak punya peran bernama "Kasir"
 * atau "Pengurus toko", jadi dipetakan ke peran pengurus yang ada:
 *
 * - Kasir / pengurus toko : Ketua, Wakil Ketua Bidang Usaha, Wakil Ketua Bidang Anggota, Sekretaris
 * - Pengurus toko saja    : Ketua, Wakil Ketua Bidang Usaha
 * - Bendahara             : Bendahara
 *
 * Penyesuaian per koperasi dilakukan lewat menu Peran (Shield).
 */
class MemberCreditPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $cashiers = ['Ketua', 'Wakil Ketua Bidang Usaha', 'Wakil Ketua Bidang Anggota', 'Sekretaris'];
        $storeManagers = ['Ketua', 'Wakil Ketua Bidang Usaha'];

        $grants = [
            MemberCreditService::PERMISSION_SELL => $cashiers,
            MemberCreditService::PERMISSION_APPROVE_OVER_LIMIT => $storeManagers,
            MemberCreditService::PERMISSION_MANAGE_LIMIT => $storeManagers,
            MemberCreditService::PERMISSION_RECEIVE_PAYMENT => [...$cashiers, 'Bendahara'],
            MemberCreditService::PERMISSION_CANCEL_PAYMENT => ['Bendahara'],
            MemberCreditService::PERMISSION_WRITE_OFF => ['Bendahara'],
            MemberCreditService::PERMISSION_MANAGE_PAYROLL => ['Bendahara'],
            MemberCreditService::PERMISSION_VIEW_REPORT => [...$storeManagers, 'Bendahara'],
        ];

        foreach ($grants as $permissionName => $roleNames) {
            $permission = Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);

            foreach (array_unique($roleNames) as $roleName) {
                $role = Role::catalog()->where('name', $roleName)->first();

                if ($role && ! $role->hasPermissionTo($permission)) {
                    $role->givePermissionTo($permission);
                }
            }
        }

        $this->ensureCreditPaymentMethods();
    }

    /**
     * Kasir hanya menampilkan "Kredit anggota" bila koperasinya punya metode pembayaran jenis ini.
     * Dibuat otomatis agar tidak ada langkah manual yang terlewat; baru tampil untuk anggota yang boleh kredit.
     */
    private function ensureCreditPaymentMethods(): void
    {
        Cooperative::query()->pluck('id')->each(function (int $cooperativeId): void {
            $exists = PaymentMethod::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('type', PaymentMethod::TYPE_MEMBER_CREDIT)
                ->exists();

            if (! $exists) {
                PaymentMethod::create([
                    'cooperative_id' => $cooperativeId,
                    'name' => 'Kredit anggota',
                    'type' => PaymentMethod::TYPE_MEMBER_CREDIT,
                    'is_active' => true,
                    'requires_proof' => false,
                    'icon' => 'heroicon-o-clock',
                ]);
            }
        });
    }
}
