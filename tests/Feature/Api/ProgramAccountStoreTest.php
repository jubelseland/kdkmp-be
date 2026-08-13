<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramPackage;
use App\Models\ProgramType;
use App\Models\User;
use App\Support\ProgramTenorCalculator;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-prog-store-'.uniqid(),
        'name' => 'Koperasi Program Store',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Program Store',
        'member_number' => 'M-PROG-STORE-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->programType = ProgramType::create([
        'code' => 'UMROH-STORE',
        'name' => 'Umroh',
        'description' => 'Program umroh',
        'is_active' => true,
    ]);

    $this->package = ProgramPackage::create([
        'cooperative_id' => $this->cooperative->id,
        'program_type_id' => $this->programType->id,
        'name' => 'Paket Store',
        'description' => 'Paket uji store',
        'price' => 12000000,
        'is_active' => true,
    ]);
});

it('membuat rekening program beserta jadwal tagihan', function () {
    $startDate = now()->toDateString();
    $preview = ProgramTenorCalculator::preview(12000000, 12, $startDate);

    $response = $this->actingAs($this->user)
        ->postJson('/api/program-accounts', [
            'program_package_id' => $this->package->id,
            'tenor_months' => 12,
            'start_date' => $startDate,
        ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Pendaftaran program tabungan berhasil')
        ->assertJsonStructure([
            'data' => [
                'id',
                'account_number',
                'status',
                'target_amount',
                'monthly_deposit',
                'start_date',
                'end_date',
                'program_package' => ['id', 'name'],
            ],
        ])
        ->assertJsonPath('data.status', 'saving')
        ->assertJsonPath('data.target_amount', 12000000)
        ->assertJsonPath('data.start_date', $preview['start_date'])
        ->assertJsonPath('data.end_date', $preview['end_date']);

    expect((float) $response->json('data.monthly_deposit'))->toBe($preview['monthly_deposit']);

    $account = ProgramAccount::query()->first();
    expect($account)->not->toBeNull();
    expect(ProgramObligation::query()->where('program_account_id', $account->id)->count())->toBe(12);

    $first = ProgramObligation::query()
        ->where('program_account_id', $account->id)
        ->orderBy('installment_number')
        ->first();

    expect($first->due_date->format('Y-m-d'))->toBe($preview['first_due_date']);
});

it('menolak paket tidak aktif atau bukan milik koperasi', function () {
    $this->package->update(['is_active' => false]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/program-accounts', [
            'program_package_id' => $this->package->id,
            'tenor_months' => 12,
            'start_date' => now()->toDateString(),
        ]);

    $response->assertNotFound()
        ->assertJsonPath('code', 'program.package_not_found');

    expect(ProgramAccount::query()->count())->toBe(0);
});

it('mengembalikan validation_failed jika payload tidak valid', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/program-accounts', [
            'program_package_id' => $this->package->id,
            'tenor_months' => 2,
            'start_date' => now()->toDateString(),
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['tenor_months']]);
});

it('kalkulasi tenor selaras dengan preview store', function () {
    $startDate = now()->toDateString();
    $preview = ProgramTenorCalculator::preview(12000000, 12, $startDate);

    $response = $this->actingAs($this->user)
        ->postJson('/api/program-packages/'.$this->package->id.'/calculate-tenor', [
            'tenor_months' => 12,
            'start_date' => $startDate,
        ]);

    $response->assertSuccessful()
        ->assertJsonPath('data.end_date', $preview['end_date'])
        ->assertJsonPath('data.first_due_date', $preview['first_due_date'])
        ->assertJsonPath('data.last_due_date', $preview['last_due_date']);

    expect((float) $response->json('data.monthly_deposit'))->toBe($preview['monthly_deposit']);
});
