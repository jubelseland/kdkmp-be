<?php

namespace App\Filament\Imports;

use App\Models\Member;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Support\Number;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class MemberImporter extends Importer
{
    protected static ?string $model = Member::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('full_name')
                ->exampleHeader('Nama Lengkap')
                ->requiredMapping()
                ->rules(['required', 'max:255'])
                ->guess(['full_name', 'nama lengkap', 'nama'])
                ->example('Jonter Simanjuntak'),

            ImportColumn::make('member_number')
                ->exampleHeader('Nomor Anggota')
                ->requiredMapping()
                ->rules(['required', 'max:50', 'distinct'])
                ->guess(['member_number', 'nomor anggota', 'no anggota', 'no. anggota', 'nomor-anggota'])
                ->example('KOPKSB-001'),

            ImportColumn::make('gender')
                ->exampleHeader('Jenis Kelamin (L/P)')
                ->requiredMapping()
                ->castStateUsing(function (?string $state): ?string {
                    if (blank($state)) return null;
                    $s = strtoupper(trim($state));
                    // Terima input L atau P, map ke male/female
                    if ($s === 'L') return 'male';
                    if ($s === 'P') return 'female';
                    // fallback: jika user mengisi teks penuh
                    $s = strtolower($state);
                    if (in_array($s, ['male', 'laki-laki', 'l'])) return 'male';
                    if (in_array($s, ['female', 'perempuan', 'p'])) return 'female';
                    return null;
                })
                ->rules(['required', 'in:male,female'])
                ->guess(['gender', 'jenis kelamin', 'jk', 'Jenis Kelamin (L/P)'])
                ->example('L'),

            ImportColumn::make('nik')
                ->exampleHeader('NIK')
                ->requiredMapping()
                ->castStateUsing(function (?string $state): ?string {
                    if (blank($state)) {
                        return null;
                    }
                    return preg_replace('/\D+/', '', (string) $state);
                })
                ->rules(['required', 'digits:16', 'distinct'])
                ->guess(['nik', 'no nik', 'no. nik'])
                ->example('3201234567890125'),

            ImportColumn::make('phone')
                ->exampleHeader('No. Telepon')
                ->requiredMapping()
                ->castStateUsing(function (?string $state): ?string {
                    if (blank($state)) return null;
                    $digits = preg_replace('/\D+/', '', (string) $state);
                    if (strlen($digits) >= 9 && str_starts_with($digits, '8')) {
                        $digits = '0' . $digits;
                    }
                    return $digits;
                })
                ->rules(['required', 'max:20'])
                ->guess(['phone', 'telepon', 'no telepon', 'no. telepon', 'hp', 'no hp', 'no. hp'])
                ->example('6281234567890'),

            // Relasi ke users: isi dengan email user pada CSV. Jika belum ada, dibuat otomatis.
            ImportColumn::make('user')
                ->exampleHeader('Email')
                ->relationship(resolveUsing: function (?string $state, array $data): ?User {
                    if (blank($state)) {
                        return null; // kolom user opsional
                    }
                    $email = strtolower(trim($state));

                    $user = User::query()->where('email', $email)->first();
                    if (! $user) {
                        $user = User::create([
                            'name' => $data['full_name'] ?? 'User',
                            'email' => $email,
                            'password' => Hash::make('password123'),
                            'cooperative_id' => Auth::user()?->cooperative_id,
                        ]);
                    } else {
                        // Sinkronkan tenant jika kosong
                        if (empty($user->cooperative_id) && Auth::user()?->cooperative_id) {
                            $user->cooperative_id = Auth::user()->cooperative_id;
                            $user->save();
                        }
                    }

                    return $user; // Filament akan mengisi user_id pada Member
                })
                ->rules(['nullable', 'email', 'max:255'])
                ->guess(['user', 'email user', 'user_email', 'email'])
                ->example('john.doe@example.com'),

            ImportColumn::make('birth_place')
                ->exampleHeader('Tempat Lahir')
                ->rules(['nullable', 'max:100'])
                ->guess(['birth_place', 'tempat lahir', 'tempat-lahir'])
                ->example('Bandung'),

            ImportColumn::make('birth_date')
                ->exampleHeader('Tanggal Lahir')
                ->rules(['nullable', 'date'])
                ->guess(['birth_date', 'tanggal lahir', 'tgl lahir', 'tgl-lahir'])
                ->example('1995-06-15'),

            ImportColumn::make('address')
                ->exampleHeader('Alamat')
                ->requiredMapping()
                ->rules(['required'])
                ->guess(['address', 'alamat'])
                ->example('Jl. Raya Kosambi No. 789, Tangerang'),

            ImportColumn::make('occupation')
                ->exampleHeader('Pekerjaan')
                ->rules(['nullable', 'max:100'])
                ->guess(['occupation', 'pekerjaan'])
                ->example('Karyawan Swasta'),

            ImportColumn::make('education')
                ->exampleHeader('Pendidikan')
                ->rules(['nullable', 'max:50'])
                ->guess(['education', 'pendidikan'])
                ->example('S1'),

            ImportColumn::make('monthly_income')
                ->exampleHeader('Penghasilan Bulanan')
                ->numeric(decimalPlaces: 2)
                ->rules(['nullable', 'numeric', 'min:0'])
                ->guess(['monthly_income', 'penghasilan bulanan', 'gaji', 'income'])
                ->example('5000000'),

            ImportColumn::make('emergency_contact_name')
                ->exampleHeader('Nama Kontak Darurat')
                ->rules(['nullable', 'max:255'])
                ->guess(['emergency_contact_name', 'kontak darurat nama', 'nama kontak darurat'])
                ->example('Budi Santoso'),

            ImportColumn::make('emergency_contact_phone')
                ->exampleHeader('No. Telepon Kontak Darurat')
                ->castStateUsing(function (?string $state): ?string {
                    if (blank($state)) return null;
                    return preg_replace('/\D+/', '', (string) $state);
                })
                ->rules(['nullable', 'max:20'])
                ->guess(['emergency_contact_phone', 'kontak darurat telepon', 'telepon kontak darurat', 'no telepon darurat', 'No. Telepon Kontak Darurat'])
                ->example('081298765432'),

            ImportColumn::make('join_date')
                ->exampleHeader('Tanggal Bergabung')
                ->rules(['nullable', 'date'])
                ->guess(['join_date', 'tanggal bergabung', 'tgl bergabung'])
                ->example('2025-01-15'),
        ];
    }

    public function resolveRecord(): Member
    {
        return Member::firstOrNew([
            'member_number' => $this->data['member_number'],
        ]);
    }

    protected function beforeSave(): void
    {
        // Set cooperative_id dari tenant/user yang sedang login (multi-tenant)
        if (empty($this->record->cooperative_id) && Auth::check()) {
            $this->record->cooperative_id = Auth::user()->cooperative_id;
        }

        // Buat/tautkan akun user jika email disediakan (via relationship kolom `user`)
        // $email = $this->data['user'] ?? null;
        // if (!blank($email)) {
        //     $user = User::query()->where('email', $email)->first();
        //     if (! $user) {
        //         $user = User::create([
        //             'name' => $this->data['user_name'] ?? ($this->data['full_name'] ?? 'User'),
        //             'email' => $email,
        //             'password' => Hash::make('password123'),
        //             'cooperative_id' => $this->record->cooperative_id,
        //         ]);
        //     } else {
        //         // Update name jika disediakan; jangan ubah password
        //         if (!blank($this->data['user_name'])) {
        //             $user->name = $this->data['user_name'];
        //             $user->save();
        //         }
        //         // Pastikan tenant selaras jika perlu
        //         if (empty($user->cooperative_id) && !empty($this->record->cooperative_id)) {
        //             $user->cooperative_id = $this->record->cooperative_id;
        //             $user->save();
        //         }
        //     }
        //     $this->record->user_id = $user->id;
        // }
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Your member import has completed and ' . Number::format($import->successful_rows) . ' ' . str('row')->plural($import->successful_rows) . ' imported.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' ' . Number::format($failedRowsCount) . ' ' . str('row')->plural($failedRowsCount) . ' failed to import.';
        }

        return $body;
    }
}
