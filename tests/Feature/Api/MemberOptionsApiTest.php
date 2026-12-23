<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-opsi-'.uniqid(),
        'name' => 'Koperasi Opsi',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $this->activeMember = fn (): Member => Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Opsi',
        'membership_status' => 'active',
    ]);
});

it('memberikan daftar pilihan pekerjaan dan pendidikan tanpa login', function (): void {
    $this->getJson('/api/v1/auth/member-options')
        ->assertSuccessful()
        ->assertJsonCount(74, 'data.occupations')
        ->assertJsonCount(13, 'data.educations')
        ->assertJsonPath('data.occupations.0', ['value' => 'tidak_bekerja', 'label' => 'Tidak Bekerja']);
});

it('menyimpan kode saat profil dikirim sebagai label', function (): void {
    $member = ($this->activeMember)();

    $this->actingAs($this->user)
        ->putJson('/api/auth/profile', ['occupation' => 'Karyawan Swasta', 'education' => 'Sarjana (S1/D4)'])
        ->assertSuccessful();

    expect($member->fresh()->only(['occupation', 'education']))
        ->toBe(['occupation' => 'karyawan_swasta', 'education' => 's1']);
});

it('menolak pekerjaan dan pendidikan di luar daftar pada ubah profil', function (): void {
    ($this->activeMember)();

    $this->actingAs($this->user)
        ->putJson('/api/auth/profile', ['occupation' => 'Astronot', 'education' => 'Kursus'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['occupation', 'education']);
});

it('menormalkan pilihan pada pengajuan anggota', function (): void {
    $submit = fn (array $data) => $this->actingAs($this->user)->post('/api/auth/verify-member', [
        'nik' => '3201010101010002',
        'full_name' => 'Calon Opsi',
        'gender' => 'female',
        'address' => 'Jl. Uji 1',
        'phone' => '081200000002',
        'birth_place' => 'Banjarmasin',
        'birth_date' => '1990-05-17',
        'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
        'selfie_photo' => UploadedFile::fake()->image('selfie.jpg'),
        ...$data,
    ], ['Accept' => 'application/json']);

    $submit(['occupation' => 'Astronot'])->assertUnprocessable()->assertJsonValidationErrors('occupation');
    $submit(['occupation' => 'TNI', 'education' => 'SMA/MA/SMK/Sederajat'])->assertSuccessful();

    expect(Member::query()->where('user_id', $this->user->id)->firstOrFail()->only(['occupation', 'education']))
        ->toBe(['occupation' => 'tni', 'education' => 'sma']);
});
