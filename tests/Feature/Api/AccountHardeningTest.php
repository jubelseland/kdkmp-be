<?php

use App\Enums\CooperativeType;
use App\Imports\MemberImport;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

beforeEach(function (): void {
    $this->makeCooperative = fn (): Cooperative => Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-keras-'.uniqid(),
        'name' => 'Koperasi Keras',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->cooperative = ($this->makeCooperative)();
    $this->admin = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->import = function (array $row = []): MemberImport {
        Auth::login($this->admin);
        $importer = new MemberImport;
        $importer->collection(collect([collect([
            'nama_lengkap' => 'Siti Aminah',
            'jenis_kelamin' => 'P',
            'nik' => '3201234567890011',
            'no_telepon' => '081234500011',
            ...$row,
        ])]));

        return $importer;
    };
    $this->imported = fn (): Member => Member::query()->where('nik', '3201234567890011')->firstOrFail();
});

it('tidak memberi akun hasil impor kata sandi bawaan', function (): void {
    config(['auth.member_import_default_password' => null]);
    ($this->import)();

    expect(Hash::check('kdkmp123', ($this->imported)()->user->password))->toBeFalse()
        ->and(($this->imported)()->user->phone)->toBe('6281234500011');
});

it('tidak mengubah status, akun, atau data kosong saat impor ulang', function (string $status): void {
    ($this->import)(['alamat' => 'Jl. Lama 1']);
    $member = ($this->imported)();
    $member->update(['membership_status' => $status]);
    $accounts = User::query()->count();

    expect(($this->import)(['nama_lengkap' => 'Siti Aminah Baru'])->getFailureCount())->toBe(0);

    expect($member->fresh())
        ->membership_status->toBe($status)
        ->user_id->toBe($member->user_id)
        ->address->toBe('Jl. Lama 1')
        ->full_name->toBe('Siti Aminah Baru')
        ->and(User::query()->count())->toBe($accounts);
})->with(['active', 'suspended']);

it('tidak menautkan akun yang bukan haknya', function (string $case): void {
    $owner = User::factory()->create([
        'email' => 'milik.orang@example.com',
        'cooperative_id' => match ($case) {
            'koperasi lain' => ($this->makeCooperative)()->id,
            'operasional platform' => null,
            default => $this->cooperative->id,
        },
    ]);
    if ($case === 'sudah punya data anggota') {
        Member::create([
            'cooperative_id' => $this->cooperative->id,
            'user_id' => $owner->id,
            'full_name' => 'Pemilik',
            'membership_status' => 'active',
        ]);
    }

    $importer = ($this->import)(['email' => 'milik.orang@example.com']);

    expect($importer->getFailureCount())->toBe(1)
        ->and(Member::query()->where('nik', '3201234567890011')->exists())->toBeFalse();
})->with(['koperasi lain', 'operasional platform', 'sudah punya data anggota']);

it('mengunci identitas anggota aktif pada ubah profil', function (string $field, string $value): void {
    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $user->id,
        'full_name' => 'Nama KTP',
        'gender' => 'male',
        'birth_date' => '1990-01-01',
        'membership_status' => 'active',
    ]);

    $this->actingAs($user)->putJson('/api/auth/profile', [$field => $value])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.identity_locked');

    $this->actingAs($user)->putJson('/api/auth/profile', [
        'full_name' => 'Nama KTP',
        'gender' => 'male',
        'birth_date' => '1990-01-01',
        'address' => 'Alamat baru',
    ])->assertSuccessful();

    expect($member->fresh()->address)->toBe('Alamat baru')
        ->and($member->fresh()->full_name)->toBe('Nama KTP');
})->with([
    ['full_name', 'Orang Lain'],
    ['gender', 'female'],
    ['birth_date', '1980-02-02'],
]);

it('membolehkan mengisi tanggal lahir yang masih kosong, tetapi tidak di masa depan', function (): void {
    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $user->id,
        'full_name' => 'Tanpa Tanggal',
        'membership_status' => 'active',
    ]);

    $this->actingAs($user)->putJson('/api/auth/profile', ['birth_date' => '2999-01-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('birth_date');
    $this->actingAs($user)->putJson('/api/auth/profile', ['birth_date' => '1995-03-03'])->assertSuccessful();
});

it('memblokir akun yang ditolak admin', function (): void {
    $user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'email' => 'ditolak@example.com',
        'status' => User::STATUS_PENDING,
    ]);
    $user->createToken('lama');

    $user->update(['status' => User::STATUS_REJECTED]);

    expect($user->tokens()->count())->toBe(0);

    $this->postJson('/api/auth/login', ['login' => 'ditolak@example.com', 'password' => 'password'])
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.account_rejected');
});
