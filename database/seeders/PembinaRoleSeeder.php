<?php

namespace Database\Seeders;

use App\Enums\RoleAudience;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PembinaRoleSeeder extends Seeder
{
    /**
     * Role tim monev/pembina di panel dinas: input monitoring & arsip KDKMP, serta Pusat Edukasi Kurir.
     * Pimpinan tetap read-only di /pimpinan. Lihat docs/product/portal-pimpinan.md Prinsip #1.
     */
    public function run(): void
    {
        $permissions = [
            // Profil KDKMP (baca saja — tidak mengubah master koperasi)
            'ViewAny:Cooperative',
            'View:Cooperative',

            // Arsip dokumen
            'ViewAny:CooperativeDocument',
            'View:CooperativeDocument',
            'Create:CooperativeDocument',
            'Update:CooperativeDocument',
            'Delete:CooperativeDocument',
            'ViewAny:CooperativeDocumentType',
            'View:CooperativeDocumentType',

            // Hasil monitoring / monev
            'ViewAny:CooperativeMonitoring',
            'View:CooperativeMonitoring',
            'Create:CooperativeMonitoring',
            'Update:CooperativeMonitoring',
            'Delete:CooperativeMonitoring',

            // Skor indikator kinerja MVP (6 rasio)
            'ViewAny:CooperativePerformanceAssessment',
            'View:CooperativePerformanceAssessment',
            'Create:CooperativePerformanceAssessment',
            'Update:CooperativePerformanceAssessment',
            'Delete:CooperativePerformanceAssessment',

            // Pilih periode (master CRUD tetap ops/dinas senior)
            'ViewAny:ReportingPeriod',
            'View:ReportingPeriod',

            // Pusat Edukasi Kurir (konten global untuk semua koperasi)
            'ViewAny:CourierEducationContent',
            'View:CourierEducationContent',
            'Create:CourierEducationContent',
            'Update:CourierEducationContent',
            'Delete:CourierEducationContent',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $role = Role::findOrCreate('pembina', 'web', RoleAudience::Platform);

        $role->syncPermissions($permissions);
    }
}
