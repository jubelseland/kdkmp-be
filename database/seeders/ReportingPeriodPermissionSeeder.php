<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class ReportingPeriodPermissionSeeder extends Seeder
{
    /**
     * Cuma bikin permission-nya. Pemberian ke role (mis. dinas_koperasi) dilakukan manual
     * lewat panel Ops > Roles — role dinas dikelola tangan, bukan lewat seeder.
     */
    public function run(): void
    {
        $permissions = [
            'ViewAny:ReportingPeriod',
            'View:ReportingPeriod',
            'Create:ReportingPeriod',
            'Update:ReportingPeriod',
            'Delete:ReportingPeriod',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }
    }
}
