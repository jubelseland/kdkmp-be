<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-bank-'.uniqid(),
        'name' => 'Koperasi Bank',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Bank',
        'member_number' => 'M-BANK-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->bankAccount = MemberBankAccount::create([
        'member_id' => $this->member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota Bank',
        'is_active' => true,
        'is_primary' => true,
        'description' => 'Rekening utama',
    ]);
});

it('mengunci kontrak daftar rekening bank dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/member-bank-accounts');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.bank_accounts.0.bank_name', 'BRI')
        ->assertJsonStructure([
            'data' => [
                'bank_accounts' => [
                    [
                        'id',
                        'bank_name',
                        'account_number',
                        'account_holder_name',
                        'is_active',
                        'is_primary',
                        'description',
                        'created_at',
                        'updated_at',
                    ],
                ],
            ],
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');

    expect($response->json('data.bank_accounts.0.created_at'))->toEndWith('Z')
        ->and($response->json('data.bank_accounts.0.updated_at'))->toEndWith('Z');
});

it('memfilter daftar rekening dan menolak filter tidak valid', function () {
    MemberBankAccount::create([
        'member_id' => $this->member->id,
        'bank_name' => 'BCA',
        'account_number' => '0987654321',
        'account_holder_name' => 'Anggota Bank',
        'is_active' => false,
        'is_primary' => false,
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/member-bank-accounts?status=inactive&per_page=10')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.bank_accounts')
        ->assertJsonPath('data.bank_accounts.0.bank_name', 'BCA');

    $this->actingAs($this->user)
        ->getJson('/api/member-bank-accounts?status=unknown')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['status']]);
});

it('mengunci kontrak detail rekening dan code not found', function () {
    $this->actingAs($this->user)
        ->getJson('/api/member-bank-accounts/'.$this->bankAccount->id)
        ->assertSuccessful()
        ->assertJsonPath('data.id', $this->bankAccount->id)
        ->assertJsonPath('data.account_number', '1234567890');

    $this->actingAs($this->user)
        ->getJson('/api/member-bank-accounts/999999')
        ->assertNotFound()
        ->assertJsonPath('code', 'member_bank_account.not_found')
        ->assertJsonMissingPath('errors');
});

it('membuat rekening dan memindahkan status utama secara atomik', function () {
    $response = $this->actingAs($this->user)->postJson('/api/member-bank-accounts', [
        'bank_name' => 'Mandiri',
        'account_number' => '1122334455',
        'account_holder_name' => 'Anggota Bank',
        'is_primary' => true,
        'is_active' => true,
        'description' => 'Rekening baru',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.bank_name', 'Mandiri')
        ->assertJsonPath('data.is_primary', true);

    expect($response->json('data.created_at'))->toEndWith('Z');

    $this->assertDatabaseHas('member_bank_accounts', [
        'id' => $this->bankAccount->id,
        'is_primary' => false,
    ]);
    $this->assertDatabaseHas('member_bank_accounts', [
        'id' => $response->json('data.id'),
        'is_primary' => true,
        'member_id' => $this->member->id,
    ]);
});

it('mengembalikan validation_failed dan menolak rekening duplikat', function () {
    $this->actingAs($this->user)
        ->postJson('/api/member-bank-accounts', [])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure([
            'errors' => [
                'bank_name',
                'account_number',
                'account_holder_name',
            ],
        ]);

    $this->actingAs($this->user)
        ->postJson('/api/member-bank-accounts', [
            'bank_name' => 'BRI',
            'account_number' => '1234567890',
            'account_holder_name' => 'Anggota Bank',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'member_bank_account.duplicate');
});

it('menolak rekening utama yang tidak aktif', function () {
    $this->actingAs($this->user)
        ->postJson('/api/member-bank-accounts', [
            'bank_name' => 'BNI',
            'account_number' => '5566778899',
            'account_holder_name' => 'Anggota Bank',
            'is_primary' => true,
            'is_active' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'member_bank_account.primary_must_be_active');
});

it('memperbarui rekening dan menonaktifkan status utama bila dinonaktifkan', function () {
    $this->actingAs($this->user)
        ->putJson('/api/member-bank-accounts/'.$this->bankAccount->id, [
            'account_holder_name' => 'Nama Baru',
            'is_active' => false,
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.account_holder_name', 'Nama Baru')
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.is_primary', false);

    $this->assertDatabaseHas('member_bank_accounts', [
        'id' => $this->bankAccount->id,
        'account_holder_name' => 'Nama Baru',
        'is_active' => false,
        'is_primary' => false,
    ]);
});

it('menghapus rekening non-terakhir dan menolak rekening aktif terakhir', function () {
    $secondary = MemberBankAccount::create([
        'member_id' => $this->member->id,
        'bank_name' => 'BCA',
        'account_number' => '0987654321',
        'account_holder_name' => 'Anggota Bank',
        'is_active' => true,
        'is_primary' => false,
    ]);

    $this->actingAs($this->user)
        ->deleteJson('/api/member-bank-accounts/'.$secondary->id)
        ->assertSuccessful()
        ->assertJsonPath('data.id', $secondary->id);

    $this->assertSoftDeleted('member_bank_accounts', [
        'id' => $secondary->id,
    ]);

    $this->actingAs($this->user)
        ->deleteJson('/api/member-bank-accounts/'.$this->bankAccount->id)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'member_bank_account.last_active');

    $this->assertDatabaseHas('member_bank_accounts', [
        'id' => $this->bankAccount->id,
        'deleted_at' => null,
    ]);
});

it('menolak penghapusan rekening yang dipakai penarikan aktif', function () {
    $savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SS-BANK',
        'minimum_amount' => 10000,
        'is_withdrawable' => true,
        'is_active' => true,
    ]);

    $savingAccount = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'SA-BANK-001',
        'balance' => 100000,
        'total_deposits' => 100000,
        'total_withdrawals' => 0,
    ]);

    SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $savingAccount->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'reason' => 'Keperluan pribadi',
        'status' => 'requested',
        'request_date' => '2026-07-21',
    ]);

    MemberBankAccount::create([
        'member_id' => $this->member->id,
        'bank_name' => 'BCA',
        'account_number' => '0987654321',
        'account_holder_name' => 'Anggota Bank',
        'is_active' => true,
        'is_primary' => false,
    ]);

    $this->actingAs($this->user)
        ->deleteJson('/api/member-bank-accounts/'.$this->bankAccount->id)
        ->assertUnprocessable()
        ->assertJsonPath('code', 'member_bank_account.in_use');

    $this->assertDatabaseHas('member_bank_accounts', [
        'id' => $this->bankAccount->id,
        'deleted_at' => null,
    ]);
});

it('tidak dapat mengakses rekening milik anggota lain', function () {
    $otherUser = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);
    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $otherUser->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-BANK-002',
        'membership_status' => 'active',
        'phone' => '081200000003',
    ]);
    $otherAccount = MemberBankAccount::create([
        'member_id' => $otherMember->id,
        'bank_name' => 'BRI',
        'account_number' => '9999888877',
        'account_holder_name' => 'Anggota Lain',
        'is_active' => true,
        'is_primary' => true,
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/member-bank-accounts/'.$otherAccount->id)
        ->assertNotFound()
        ->assertJsonPath('code', 'member_bank_account.not_found');

    $this->actingAs($this->user)
        ->putJson('/api/member-bank-accounts/'.$otherAccount->id, [
            'account_holder_name' => 'Diambil Alih',
        ])
        ->assertNotFound()
        ->assertJsonPath('code', 'member_bank_account.not_found');
});
