<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\CooperativeDocument;
use App\Models\CooperativeDocumentType;
use App\Models\CooperativeOfficial;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'slug' => 'koperasi-info-'.uniqid(),
        'name' => 'Koperasi Info',
        'legal_number' => 'AHU-INFO-001',
        'established_date' => '2020-01-15',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Info',
        'member_number' => 'M-INFO-001',
        'membership_status' => 'active',
        'gender' => 'female',
        'phone' => '081234567891',
    ]);
});

it('mengembalikan lima bagian informasi koperasi', function () {
    $type = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-INFO',
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);

    SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $type->id,
        'account_number' => 'ACC-INFO-001',
        'balance' => 100000,
        'total_deposits' => 100000,
        'total_withdrawals' => 0,
    ]);

    CooperativeOfficial::create([
        'cooperative_id' => $this->cooperative->id,
        'nik' => '3201000000000001',
        'name' => 'Budi Ketua',
        'board_role' => 'PENGURUS',
        'position' => 'Ketua',
    ]);
    CooperativeOfficial::create([
        'cooperative_id' => $this->cooperative->id,
        'nik' => '3201000000000002',
        'position' => 'Anggota Pengawas',
        'name' => 'Sari Pengawas',
        'board_role' => 'PENGAWAS',
    ]);

    $adType = CooperativeDocumentType::firstOrCreate(['code' => 'ad'], ['name' => 'Anggaran Dasar (AD)', 'sort_order' => 3]);
    CooperativeDocument::create([
        'cooperative_id' => $this->cooperative->id,
        'cooperative_document_type_id' => $adType->id,
        'file_path' => 'documents/ad-info.pdf',
        'uploaded_at' => now(),
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/cooperative/information');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.profile.name', 'Koperasi Info')
        ->assertJsonPath('data.profile.established_date', '2020-01-15')
        ->assertJsonPath('data.officials.pengurus.0.name', 'Budi Ketua')
        ->assertJsonCount(1, 'data.officials.pengawas')
        ->assertJsonPath('data.savings.total_balance', 100000)
        ->assertJsonPath('data.savings.by_type.0.accounts_count', 1)
        ->assertJsonPath('data.members.total_active', 1)
        ->assertJsonPath('data.members.female', 1)
        ->assertJsonMissingPath('data.officials.pengurus.0.nik')
        ->assertJsonStructure([
            'data' => [
                'profile' => ['id', 'name', 'legal_number', 'address', 'village', 'district', 'regency', 'province', 'phone', 'email', 'logo', 'business_activities'],
                'documents' => [['code', 'name', 'is_required', 'is_uploaded', 'file_name', 'file_url', 'uploaded_at']],
                'officials' => ['pengurus', 'pengawas'],
                'savings' => ['total_balance', 'by_type'],
                'members' => ['total_active', 'male', 'female', 'joined_this_year', 'total_inactive'],
            ],
        ]);

    $ad = collect($response->json('data.documents'))->firstWhere('code', 'ad');
    expect($ad['is_uploaded'])->toBeTrue()->and($ad['file_name'])->toBe('ad-info.pdf');
});

it('menolak akses tanpa autentikasi', function () {
    $this->getJson('/api/cooperative/information')->assertUnauthorized();
});

it('tidak membocorkan data koperasi lain', function () {
    $other = Cooperative::create([
        'slug' => 'koperasi-lain-'.uniqid(),
        'name' => 'Koperasi Lain',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    CooperativeOfficial::create(['cooperative_id' => $other->id, 'nik' => '3201000000000003', 'position' => 'Ketua', 'board_role' => 'PENGURUS', 'name' => 'Orang Lain']);

    $this->actingAs($this->user)->getJson('/api/cooperative/information')
        ->assertSuccessful()
        ->assertJsonPath('data.profile.name', 'Koperasi Info')
        ->assertJsonCount(0, 'data.officials.pengurus');
});
