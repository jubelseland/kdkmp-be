<?php

use App\Enums\CooperativeType;
use App\Enums\EmploymentStatus;
use App\Models\Agency;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberEmployment;
use App\Models\User;
use App\Services\Employment\MemberEmploymentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('s3');

    $this->cooperative = Cooperative::create(['name' => 'Koperasi Pegawai', 'type' => CooperativeType::Umum, 'status' => 'active']);
    $this->cooperative->forceFill(['employee_features_enabled' => true])->save();
    $this->agency = Agency::factory()->for($this->cooperative)->create(['name' => 'Dinas Pendidikan']);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->submit = fn (array $data = []) => $this->actingAs($this->user)->post('/api/v1/auth/verify-member', [
        'nik' => '3201010101010001',
        'full_name' => 'Calon Anggota',
        'gender' => 'female',
        'address' => 'Jl. Uji 1',
        'birth_place' => 'Serang',
        'birth_date' => '1990-05-17',
        'phone' => '081200000001',
        'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
        'selfie_photo' => UploadedFile::fake()->image('selfie.jpg'),
        ...$data,
    ], ['Accept' => 'application/json']);
});

it('memberi pilihan status dan OPD aktif koperasi akun tanpa kontak bendahara', function (): void {
    Agency::factory()->for($this->cooperative)->inactive()->create();
    Agency::factory()->create();

    $this->getJson('/api/v1/auth/employment-options')->assertUnauthorized();

    $this->actingAs($this->user)->getJson('/api/v1/auth/employment-options')
        ->assertOk()
        ->assertJsonPath('data.enabled', true)
        ->assertJsonPath('data.statuses.*.value', ['pns', 'pppk', 'non_asn', 'retired'])
        ->assertJsonPath('data.agencies', [['id' => $this->agency->id, 'name' => 'Dinas Pendidikan', 'code' => $this->agency->code]]);
});

it('menyimpan data kepegawaian saat anggota mendaftar', function (): void {
    ($this->submit)([
        'employment_status' => 'pns',
        'agency_id' => $this->agency->id,
        'nip' => '19850101 201001 1 001',
        'grade' => 'III/a',
        'service_end_date' => '2043-02-01',
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.employment.status', 'pns')
        ->assertJsonPath('data.employment.agency.name', 'Dinas Pendidikan')
        ->assertJsonPath('data.employment.nip', '198501012010011001');

    expect(Member::query()->sole()->employment)
        ->status->toBe(EmploymentStatus::Pns)
        ->grade->toBe('III/a');

    $this->getJson('/api/v1/auth/profile')
        ->assertOk()
        ->assertJsonPath('data.member.employment.service_end_date', '2043-02-01');
});

it('menolak data kepegawaian yang tidak lengkap atau tidak sesuai', function (array $data, array $fields): void {
    ($this->submit)($data)->assertUnprocessable()->assertJsonValidationErrors($fields);

    expect(Member::query()->count())->toBe(0);
})->with([
    'tanpa status' => [[], ['employment_status']],
    'status asing' => [['employment_status' => 'asn'], ['employment_status']],
    'PNS tanpa NIP dan OPD' => [['employment_status' => 'pns'], ['nip', 'agency_id']],
    'golongan PPPK untuk PNS' => [['employment_status' => 'pns', 'grade' => 'IX'], ['grade']],
    'tanggal salah format' => [['employment_status' => 'retired', 'service_end_date' => '01-02-2043'], ['service_end_date']],
]);

it('menolak OPD koperasi lain dan NIP yang sudah dipakai', function (): void {
    $other = Member::create(['cooperative_id' => $this->cooperative->id, 'nik' => '3201010101010002', 'full_name' => 'Lain', 'membership_status' => 'active']);
    app(MemberEmploymentService::class)->save($other, ['status' => 'pns', 'agency_id' => $this->agency->id, 'nip' => '198501012010011001']);

    ($this->submit)(['employment_status' => 'pppk', 'agency_id' => Agency::factory()->create()->id, 'nip' => '198501012010011001'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['agency_id', 'nip']);
});

it('memperbarui data kepegawaian saat anggota yang ditolak mengajukan ulang', function (): void {
    $member = Member::create([
        'cooperative_id' => $this->cooperative->id, 'user_id' => $this->user->id,
        'nik' => '3201010101010001', 'full_name' => 'Calon Anggota', 'membership_status' => 'inactive',
    ]);
    app(MemberEmploymentService::class)->save($member, ['status' => 'pns', 'agency_id' => $this->agency->id, 'nip' => '198501012010011001']);

    ($this->submit)(['employment_status' => 'retired', 'nip' => '198501012010011001'])->assertSuccessful();

    expect(MemberEmployment::query()->sole())
        ->member_id->toBe($member->id)
        ->status->toBe(EmploymentStatus::Retired)
        ->agency_id->toBeNull();
});

it('tidak mengubah pendaftaran koperasi yang fitur pegawainya mati', function (): void {
    $this->cooperative->forceFill(['employee_features_enabled' => false])->save();

    $this->actingAs($this->user)->getJson('/api/v1/auth/employment-options')->assertOk()->assertJsonPath('data.enabled', false);

    ($this->submit)(['employment_status' => 'pns'])->assertSuccessful()->assertJsonMissingPath('data.employment');
    $this->getJson('/api/v1/auth/profile')->assertOk()->assertJsonMissingPath('data.member.employment');

    expect(MemberEmployment::query()->count())->toBe(0);
});
