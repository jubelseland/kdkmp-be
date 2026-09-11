<?php

namespace Database\Seeders;

use App\Enums\Affiliation;
use App\Models\Cooperative;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionTeam;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Ambil koperasi pertama
        $cooperative = Cooperative::first();

        if (! $cooperative) {
            $this->command->error('Cooperative not found. Please run CooperativeSeeder first.');

            return;
        }

        $password = Hash::make('password');

        // 1. Super Admin (cooperative_id = null, affiliation ops)
        User::query()->updateOrCreate(
            ['email' => 'superadmin@kdkmp.co.id'],
            [
                'cooperative_id' => null,
                'affiliation' => Affiliation::Ops,
                'name' => 'Super Admin',
                'password' => $password,
                'email_verified_at' => now(),
                'status' => 'approved',
            ],
        );

        // 2. Admin Koperasi
        User::query()->updateOrCreate(
            ['email' => 'ketuakoperasi@kdkmp.co.id'],
            [
                'cooperative_id' => $cooperative->id,
                'affiliation' => Affiliation::Cooperative,
                'name' => 'Ketua Koperasi',
                'password' => $password,
                'email_verified_at' => now(),
                'status' => 'approved',
            ],
        );

        // 3. Pimpinan (portal /pimpinan)
        $pimpinan = User::query()->updateOrCreate(
            ['email' => 'pimpinan@kdkmp.co.id'],
            [
                'cooperative_id' => null,
                'affiliation' => Affiliation::Pimpinan,
                'name' => 'Pimpinan Dinas',
                'password' => $password,
                'email_verified_at' => now(),
                'status' => 'approved',
            ],
        );

        // 4. Pembina / monev (portal /dinas)
        $pembina = User::query()->updateOrCreate(
            ['email' => 'pembina@kdkmp.co.id'],
            [
                'cooperative_id' => null,
                'affiliation' => Affiliation::Dinas,
                'name' => 'Tim Pembina Monev',
                'password' => $password,
                'email_verified_at' => now(),
                'status' => 'approved',
            ],
        );

        PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

        $pimpinanRole = Role::catalog()->where('name', 'pimpinan')->where('guard_name', 'web')->first();
        if ($pimpinanRole) {
            $pimpinan->syncRoles([$pimpinanRole]);
        }

        $pembinaRole = Role::catalog()->where('name', 'pembina')->where('guard_name', 'web')->first();
        if ($pembinaRole) {
            $pembina->syncRoles([$pembinaRole]);
        }

        $this->command?->info('Users created successfully:');
        $this->command?->info('- Super Admin: superadmin@kdkmp.co.id');
        $this->command?->info('- Ketua Koperasi: ketuakoperasi@kdkmp.co.id');
        $this->command?->info('- Pimpinan: pimpinan@kdkmp.co.id');
        $this->command?->info('- Pembina/Monev: pembina@kdkmp.co.id');
        $this->command?->info('Password for all users: password');
    }
}
