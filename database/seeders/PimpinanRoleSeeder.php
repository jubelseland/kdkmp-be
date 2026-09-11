<?php

namespace Database\Seeders;

use App\Enums\RoleAudience;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PimpinanRoleSeeder extends Seeder
{
    /**
     * Role portal pimpinan: hanya baca profil & kondisi KDKMP.
     * Input dinas (monitoring, skor, temuan, rekomendasi) tetap di panel superadmin.
     */
    public function run(): void
    {
        $permissions = [
            'ViewAny:Cooperative',
            'View:Cooperative',
            'ViewAny:CooperativeDocument',
            'View:CooperativeDocument',
            'ViewAny:CooperativeMonitoring',
            'View:CooperativeMonitoring',
            'ViewAny:CooperativePerformanceAssessment',
            'View:CooperativePerformanceAssessment',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $role = Role::findOrCreate('pimpinan', 'web', RoleAudience::Platform);

        $role->givePermissionTo($permissions);
    }
}
