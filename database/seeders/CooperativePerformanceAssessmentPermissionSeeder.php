<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class CooperativePerformanceAssessmentPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'ViewAny:CooperativePerformanceAssessment',
            'View:CooperativePerformanceAssessment',
            'Create:CooperativePerformanceAssessment',
            'Update:CooperativePerformanceAssessment',
            'Delete:CooperativePerformanceAssessment',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }
    }
}
