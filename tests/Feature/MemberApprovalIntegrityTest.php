<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-setuju-'.uniqid(),
        'name' => 'Koperasi Setuju',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    foreach (['Simpanan Pokok', 'Simpanan Wajib', 'Simpanan Sukarela'] as $name) {
        SavingType::create([
            'cooperative_id' => $this->cooperative->id,
            'name' => $name,
            'code' => strtoupper(substr($name, 9, 3)).uniqid(),
            'minimum_amount' => 10000,
            'is_active' => true,
        ]);
    }
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Calon',
        'nik' => '3201010101010002',
        'membership_status' => 'pending',
    ]);
});

it('membatalkan seluruh persetujuan bila salah satu langkah gagal', function (): void {
    SavingAccount::creating(function (): void {
        if (SavingAccount::query()->where('member_id', $this->member->id)->exists()) {
            throw new RuntimeException('rekening kedua gagal');
        }
    });

    expect(fn () => $this->member->approve())->toThrow(RuntimeException::class);

    expect($this->member->fresh()->membership_status)->toBe('pending')
        ->and($this->member->fresh()->member_number)->toBeNull()
        ->and(SavingAccount::query()->where('member_id', $this->member->id)->count())->toBe(0);
});

it('menyimpan alasan penolakan dan menampilkannya ke pendaftar', function (): void {
    $admin = User::factory()->create(['cooperative_id' => null]);

    $this->member->reject('Foto KTP buram', $admin->id);

    expect($this->member->fresh())
        ->membership_status->toBe('inactive')
        ->rejection_reason->toBe('Foto KTP buram')
        ->rejected_by->toBe($admin->id)
        ->rejected_at->not->toBeNull();

    $this->actingAs($this->user)
        ->getJson('/api/auth/member-verification-status')
        ->assertSuccessful()
        ->assertJsonPath('data.member.rejection_reason', 'Foto KTP buram');
});

it('menghapus alasan penolakan saat pendaftar mengajukan ulang', function (): void {
    Storage::fake('s3');
    $this->member->reject('Foto KTP buram');

    $this->actingAs($this->user)->post('/api/auth/verify-member', [
        'nik' => '3201010101010002',
        'full_name' => 'Calon',
        'gender' => 'male',
        'birth_place' => 'Banjarmasin',
        'birth_date' => '1990-01-01',
        'address' => 'Jl. Uji',
        'phone' => '081200000002',
        'ktp_photo' => UploadedFile::fake()->image('ktp.jpg'),
        'selfie_photo' => UploadedFile::fake()->image('selfie.jpg'),
    ], ['Accept' => 'application/json'])->assertSuccessful();

    expect($this->member->fresh())
        ->membership_status->toBe('pending')
        ->rejection_reason->toBeNull()
        ->rejected_at->toBeNull();
});

it('hanya memproses pengajuan yang masih menunggu', function (string $first, string $second): void {
    $stale = Member::query()->findOrFail($this->member->id);
    $first === 'approve' ? $this->member->approve() : $this->member->reject('Data tidak sesuai');

    expect(fn () => $second === 'approve' ? $stale->approve() : $stale->reject('Terlambat'))
        ->toThrow(RuntimeException::class, 'sudah diproses');

    expect($this->member->fresh()->membership_status)->toBe($first === 'approve' ? 'active' : 'inactive');
})->with([
    'setujui setelah ditolak' => ['reject', 'approve'],
    'tolak setelah disetujui' => ['approve', 'reject'],
]);
