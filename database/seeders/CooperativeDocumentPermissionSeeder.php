<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class CooperativeDocumentPermissionSeeder extends Seeder
{
    /**
     * Cuma bikin permission-nya. Assign ke role `pembina` lewat PembinaRoleSeeder.
     * Role lain (Ketua Koperasi, dst.) tetap bisa di-assign manual lewat Ops > Roles.
     */
    public function run(): void
    {
        $permissions = [
            'ViewAny:CooperativeDocumentType',
            'View:CooperativeDocumentType',
            'Create:CooperativeDocumentType',
            'Update:CooperativeDocumentType',
            'Delete:CooperativeDocumentType',
            'ViewAny:CooperativeDocument',
            'View:CooperativeDocument',
            'Create:CooperativeDocument',
            'Update:CooperativeDocument',
            'Delete:CooperativeDocument',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }
    }
}
