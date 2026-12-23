<?php

namespace Database\Seeders;

use App\Enums\Affiliation;
use App\Models\Cooperative;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionTeam;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Akun pengurus contoh untuk KDMP DESA MARGAMULYA (Kab. Tangerang, Kec. Balaraja, Desa Cangkudu).
 *
 *   php artisan db:seed --class=MargamulyaPengurusSeeder
 *
 * Akun yang emailnya sudah ada dilewati (tidak diubah), jadi aman dijalankan ulang.
 * Kata sandi semua akun baru: password
 */
class MargamulyaPengurusSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string}> nama, email, role */
    private const ACCOUNTS = [
        ['Ketua Test', 'ketua@margamulya.dummy.test', 'Ketua'],
        ['Wakil Usaha Test', 'wakil-usaha@margamulya.dummy.test', 'Wakil Ketua Bidang Usaha'],
        ['Wakil Anggota Test', 'wakil-anggota@margamulya.dummy.test', 'Wakil Ketua Bidang Anggota'],
        ['Sekretaris Test', 'sekretaris@margamulya.dummy.test', 'Sekretaris'],
        ['Bendahara Test', 'bendahara@margamulya.dummy.test', 'Bendahara'],
        ['Ketua Pengawas Test', 'ketua-pengawas@margamulya.dummy.test', 'Ketua Pengawas'],
        ['Anggota Pengawas Test', 'anggota-pengawas@margamulya.dummy.test', 'Anggota Pengawas'],
        ['Kasir Test', 'kasir@margamulya.dummy.test', 'Wakil Ketua Bidang Usaha'],
    ];

    public function run(): void
    {
        $cooperative = Cooperative::query()->where('name', 'KDMP DESA MARGAMULYA')->first();

        if (! $cooperative) {
            $this->command?->error('Koperasi KDMP DESA MARGAMULYA belum ada. Jalankan CooperativeSeeder dulu.');

            return;
        }

        $password = Hash::make('password');

        foreach (self::ACCOUNTS as [$name, $email, $roleName]) {
            if (User::query()->where('email', $email)->exists()) {
                $this->command?->line("Lewati {$email} (sudah ada)");

                continue;
            }

            $role = Role::catalog()->where('name', $roleName)->where('guard_name', 'web')->first();

            if (! $role) {
                $this->command?->warn("Role {$roleName} tidak ditemukan, {$email} dilewati.");

                continue;
            }

            $user = User::query()->create([
                'cooperative_id' => $cooperative->id,
                'affiliation' => Affiliation::Cooperative,
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now(),
                'status' => 'approved',
            ]);

            PermissionTeam::syncUserRoles($user, [$role->id]);

            $this->command?->info("Dibuat {$email} ({$roleName})");
        }
    }
}
