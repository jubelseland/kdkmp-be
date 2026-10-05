<?php

namespace Database\Seeders;

use App\Enums\RoleAudience;
use App\Models\Role;
use Illuminate\Database\Seeder;

class AdminRolesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Daftar role struktural koperasi yang ingin Anda pakai di sistem
        // Sesuaikan / tambah sesuai kebutuhan
        $roles = [
            'Ketua',
            'Wakil Ketua Bidang Usaha',
            'Wakil Ketua Bidang Anggota',
            'Sekretaris',
            'Bendahara',
            'Ketua Pengawas',
            'Anggota Pengawas',
        ];

        foreach ($roles as $roleName) {
            Role::findOrCreate($roleName, 'web', RoleAudience::Cooperative);
        }
    }
}
