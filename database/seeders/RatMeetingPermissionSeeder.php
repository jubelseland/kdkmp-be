<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class RatMeetingPermissionSeeder extends Seeder
{
    /**
     * Membuat permission Rapat Anggota (RAT). Penugasan ke role dilakukan lewat Ops > Roles.
     */
    public function run(): void
    {
        foreach (['ViewAny', 'View', 'Create', 'Update', 'Delete'] as $ability) {
            Permission::firstOrCreate([
                'name' => "{$ability}:RatMeeting",
                'guard_name' => 'web',
            ]);
        }
    }
}
