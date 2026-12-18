<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-syarat-'.uniqid(),
        'name' => 'Koperasi Syarat',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->savingType = fn (string $name, int $amount) => SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => $name,
        'code' => str($name)->slug()->toString(),
        'minimum_amount' => $amount,
        'is_active' => true,
    ]);

    $this->submit = fn (array $data = []) => $this->actingAs($this->user)->post('/api/auth/verify-member', [
        'nik' => '3201010101010003',
        'full_name' => 'Calon Syarat',
        'gender' => 'male',
        'address' => 'Jl. Uji 1',
        'phone' => '081200000003',
        'birth_place' => 'Banjarmasin',
        'birth_date' => '1990-05-17',
        'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
        'selfie_photo' => UploadedFile::fake()->image('selfie.jpg'),
        ...$data,
    ], ['Accept' => 'application/json']);

    $this->member = fn (): Member => Member::query()->where('user_id', $this->user->id)->firstOrFail();
});

it('memberikan syarat keanggotaan beserta nominal simpanan koperasi pengguna', function (): void {
    ($this->savingType)('Simpanan Pokok', 100000);
    ($this->savingType)('Simpanan Wajib', 25000);

    $this->actingAs($this->user)->getJson('/api/v1/auth/membership-terms')
        ->assertSuccessful()
        ->assertJsonPath('data.version', config('membership_terms.version'))
        ->assertJsonPath('data.is_draft', true)
        ->assertJsonPath('data.savings.pokok', 100000)
        ->assertJsonPath('data.savings.wajib', 25000)
        ->assertJsonStructure(['data' => ['title', 'sections' => [['title', 'points']]]]);
});

it('mengembalikan nominal kosong bila koperasi belum mengaturnya', function (): void {
    $this->actingAs($this->user)->getJson('/api/v1/auth/membership-terms')
        ->assertSuccessful()
        ->assertJsonPath('data.savings.pokok', null)
        ->assertJsonPath('data.savings.wajib', null);
});

it('menolak syarat keanggotaan tanpa login', function (): void {
    $this->getJson('/api/v1/auth/membership-terms')->assertUnauthorized();
});

it('mencatat versi dan waktu persetujuan saat pendaftaran', function (): void {
    $this->freezeSecond();

    ($this->submit)(['terms_version' => config('membership_terms.version')])
        ->assertSuccessful()
        ->assertJsonPath('data.terms_version', config('membership_terms.version'));

    expect(($this->member)()->terms_version)->toBe(config('membership_terms.version'))
        ->and(($this->member)()->terms_accepted_at->toDateTimeString())->toBe(now()->toDateTimeString());
});

it('menolak persetujuan atas versi syarat yang sudah lama', function (): void {
    ($this->submit)(['terms_version' => '0.0'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('terms_version');
});

it('masih menerima pendaftaran dari aplikasi lama tanpa persetujuan', function (): void {
    ($this->submit)()->assertSuccessful();

    expect(($this->member)()->terms_version)->toBeNull()
        ->and(($this->member)()->terms_accepted_at)->toBeNull();
});
