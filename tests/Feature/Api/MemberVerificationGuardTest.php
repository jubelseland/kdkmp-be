<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-verif-'.uniqid(),
        'name' => 'Koperasi Verifikasi',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->submit = fn (array $data = [], ?User $as = null) => $this->actingAs($as ?? $this->user)
        ->post('/api/auth/verify-member', [
            'nik' => '3201010101010001',
            'full_name' => 'Calon Anggota',
            'gender' => 'female',
            'address' => 'Jl. Uji 1',
            'phone' => '081200000001',
            'birth_place' => 'Banjarmasin',
            'birth_date' => '1990-05-17',
            'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
            'selfie_photo' => UploadedFile::fake()->image('selfie.jpg'),
            ...$data,
        ], ['Accept' => 'application/json']);

    $this->member = fn (string $status, array $data = []): Member => Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Lama',
        'nik' => '3201010101010001',
        'member_number' => 'AG-'.uniqid(),
        'membership_status' => $status,
        ...$data,
    ]);
});

it('menolak pengajuan ulang dari anggota yang ditangguhkan', function (string $nik): void {
    ($this->member)('suspended');

    ($this->submit)(['nik' => $nik])
        ->assertForbidden()
        ->assertJsonPath('code', 'auth.member_suspended');

    expect(Member::query()->where('user_id', $this->user->id)->count())->toBe(1);
})->with(['NIK sama' => '3201010101010001', 'NIK lain' => '3201010101010099']);

it('tidak meloloskan penangguhan walau data anggotanya sudah dihapus', function (): void {
    ($this->member)('suspended')->delete();

    ($this->submit)(['nik' => '3201010101010099'])->assertForbidden();
});

it('membolehkan anggota yang keluar mendaftar lagi dengan data lamanya', function (): void {
    $member = ($this->member)('resigned', ['resign_date' => now()]);

    ($this->submit)()->assertSuccessful();

    expect(Member::query()->where('user_id', $this->user->id)->count())->toBe(1)
        ->and($member->fresh()->membership_status)->toBe('pending')
        ->and($member->fresh()->resign_date)->toBeNull()
        ->and($member->fresh()->member_number)->toBe($member->member_number);
});

it('tidak menyerahkan data anggota terhapus milik akun lain', function (): void {
    $deleted = ($this->member)('active');
    $deleted->delete();
    $other = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    ($this->submit)([], $other)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.nik_unavailable');

    expect($deleted->fresh()->trashed())->toBeTrue()
        ->and($deleted->fresh()->user_id)->toBe($this->user->id);
});

it('memvalidasi NIK dan tanggal lahir', function (array $data, string $field): void {
    ($this->submit)($data)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'NIK kurang dari 16 digit' => [['nik' => '32010101'], 'nik'],
    'NIK bukan angka' => [['nik' => '32010101010100AB'], 'nik'],
    'lahir di masa depan' => [['birth_date' => '2999-01-01'], 'birth_date'],
]);

it('mewajibkan tempat dan tanggal lahir', function (string $field): void {
    ($this->submit)([$field => ''])->assertUnprocessable()->assertJsonValidationErrors($field);
})->with(['birth_place', 'birth_date']);

it('memakai nomor HP akun bila nomor tidak diisi', function (): void {
    $this->user->forceFill(['phone' => '6281255550000'])->save();

    ($this->submit)(['phone' => ''])->assertSuccessful();

    expect(Member::query()->where('user_id', $this->user->id)->value('phone'))->toBe('6281255550000');
});

it('merapikan nomor HP yang diisi dan menolak yang tidak valid', function (): void {
    ($this->submit)(['phone' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    ($this->submit)(['phone' => '0812-0000-0009'])->assertSuccessful();

    expect(Member::query()->where('user_id', $this->user->id)->value('phone'))->toBe('6281200000009');
});

it('tidak membuat pengajuan bila foto gagal diunggah', function (): void {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('putFileAs')->andReturn('members/documents/ktp.jpg', false);
    $disk->shouldReceive('delete')->once();
    Storage::shouldReceive('disk')->andReturn($disk);

    ($this->submit)()
        ->assertUnprocessable()
        ->assertJsonPath('code', 'auth.upload_failed');

    expect(Member::query()->where('user_id', $this->user->id)->exists())->toBeFalse();
});
