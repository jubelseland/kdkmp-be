<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class CooperativeMonitoringPermissionSeeder extends Seeder
{
    /**
     * Cuma bikin permission-nya. Assign ke role `pembina` lewat PembinaRoleSeeder.
     * Role dinas lain tetap bisa di-assign manual lewat panel Ops > Roles.
     */
    public function run(): void
    {
        $permissions = [
            'ViewAny:CooperativeMonitoring',
            'View:CooperativeMonitoring',
            'Create:CooperativeMonitoring',
            'Update:CooperativeMonitoring',
            'Delete:CooperativeMonitoring',
            // Akun koperasi mengunggah bukti tindak lanjut (monitoring dua arah).
            'Submit:CooperativeMonitoringFinding',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }
    }
}
