<?php

use App\Enums\CooperativeType;
use App\Exceptions\SavingOperationException;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;
use App\Services\SavingWithdrawalService;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-wd-'.uniqid(),
        'name' => 'Koperasi Withdrawal',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Withdrawal',
        'member_number' => 'M-WD-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-WD',
        'minimum_amount' => 10000,
        'is_withdrawable' => true,
        'is_active' => true,
    ]);

    $this->savingAccount = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $this->savingType->id,
        'account_number' => 'ACC-WD-1',
        'balance' => 100000,
        'total_deposits' => 100000,
        'total_withdrawals' => 0,
    ]);

    $this->bankAccount = MemberBankAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota Withdrawal',
        'is_active' => true,
        'is_primary' => true,
    ]);
});

it('mengunci kontrak daftar penarikan dengan resource dan meta.pagination', function () {
    SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->savingAccount->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'reason' => 'Keperluan pribadi',
        'status' => 'requested',
        'request_date' => '2026-07-17',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/savings/withdrawals');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'withdrawals' => [
                    [
                        'id',
                        'bank_reference_number',
                        'amount',
                        'reason',
                        'status',
                        'request_date',
                        'saving_account' => [
                            'id',
                            'account_number',
                            'saving_type' => ['id', 'name', 'code'],
                            'balance',
                        ],
                        'member_bank_account' => [
                            'id',
                            'bank_name',
                            'account_number',
                            'account_holder_name',
                        ],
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
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonPath('data.withdrawals.0.request_date', '2026-07-17')
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.withdrawals.0.approved_by');
});

it('mengunci kontrak detail penarikan', function () {
    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->savingAccount->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'status' => 'requested',
        'request_date' => '2026-07-17',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/savings/withdrawals/'.$withdrawal->id);

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'id',
                'bank_reference_number',
                'amount',
                'status',
                'request_date',
                'saving_account',
                'member_bank_account',
                'approved_by',
                'disbursed_by',
                'created_at',
                'updated_at',
            ],
        ])
        ->assertJsonPath('data.request_date', '2026-07-17')
        ->assertJsonPath('data.approved_by', null);
});

it('membuat permintaan penarikan dengan struktur created', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/withdrawals', [
            'saving_account_id' => $this->savingAccount->id,
            'amount' => 25000,
            'reason' => 'Keperluan pribadi',
            'member_bank_account_id' => $this->bankAccount->id,
        ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'data' => [
                'id',
                'bank_reference_number',
                'amount',
                'status',
                'request_date',
            ],
        ])
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.amount', 25000)
        ->assertJsonMissingPath('data.saving_account');

    $this->assertDatabaseHas('saving_withdrawals', [
        'member_id' => $this->member->id,
        'saving_account_id' => $this->savingAccount->id,
        'amount' => 25000,
        'status' => 'requested',
    ]);

    expect((float) $this->savingAccount->fresh()->balance)->toBe(100000.0);
});

it('mengembalikan validation_failed untuk payload penarikan kosong', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/withdrawals', []);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['saving_account_id', 'amount', 'member_bank_account_id']]);
});

it('menolak penarikan jika saldo tidak mencukupi', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/withdrawals', [
            'saving_account_id' => $this->savingAccount->id,
            'amount' => 150000,
            'member_bank_account_id' => $this->bankAccount->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'saving.insufficient_balance');

    expect(SavingWithdrawal::query()->count())->toBe(0);
});

it('membatalkan permintaan penarikan yang masih requested', function () {
    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->savingAccount->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'status' => 'requested',
        'request_date' => now()->toDateString(),
    ]);

    $response = $this->actingAs($this->user)
        ->putJson('/api/savings/withdrawals/'.$withdrawal->id.'/cancel');

    $response->assertSuccessful()
        ->assertJsonPath('data.id', $withdrawal->id)
        ->assertJsonPath('data.status', 'cancelled');

    expect($withdrawal->fresh()->status)->toBe('cancelled');
});

it('menolak pembatalan penarikan yang sudah diproses', function () {
    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->savingAccount->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'status' => 'approved',
        'request_date' => now()->toDateString(),
    ]);

    $response = $this->actingAs($this->user)
        ->putJson('/api/savings/withdrawals/'.$withdrawal->id.'/cancel');

    $response->assertStatus(422)
        ->assertJsonPath('code', 'saving.withdrawal_not_cancellable');
});

it('menolak penarikan untuk jenis simpanan yang tidak bisa ditarik', function () {
    $this->savingType->update(['is_withdrawable' => false]);

    $this->actingAs($this->user)->postJson('/api/savings/withdrawals', [
        'saving_account_id' => $this->savingAccount->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
    ])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'saving.not_withdrawable');

    expect(SavingWithdrawal::query()->count())->toBe(0);
});

it('tidak menyetujui penarikan yang jenis simpanannya tidak bisa ditarik', function () {
    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->savingAccount->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'amount' => 25000,
        'status' => 'requested',
        'request_date' => now()->toDateString(),
    ]);
    $this->savingType->update(['is_withdrawable' => false]);

    expect(fn () => app(SavingWithdrawalService::class)->approve($withdrawal, $this->user->id))
        ->toThrow(SavingOperationException::class)
        ->and($withdrawal->fresh()->status)->toBe('requested');
});

it('menerima penarikan tunai tanpa rekening bank', function () {
    Sanctum::actingAs($this->user);

    $this->withHeader('Idempotency-Key', 'wd-tunai-1')
        ->postJson('/api/v1/savings/withdrawals', [
            'saving_account_id' => $this->savingAccount->id,
            'amount' => 25000,
            'disbursement_method' => 'cash',
        ])
        ->assertCreated();

    $withdrawal = SavingWithdrawal::sole();

    expect($withdrawal->member_bank_account_id)->toBeNull()
        ->and($withdrawal->disbursement_method)->toBe('cash');

    $this->getJson('/api/v1/savings/withdrawals/'.$withdrawal->id)
        ->assertSuccessful()
        ->assertJsonPath('data.disbursement_method', 'cash')
        ->assertJsonPath('data.member_bank_account', null);

    $this->getJson('/api/v1/savings/withdrawals')->assertSuccessful();
});

it('tetap mewajibkan rekening bank selain untuk tunai', function (?string $method) {
    Sanctum::actingAs($this->user);

    $this->withHeader('Idempotency-Key', 'wd-tanpa-rekening-'.$method)
        ->postJson('/api/v1/savings/withdrawals', array_filter([
            'saving_account_id' => $this->savingAccount->id,
            'amount' => 25000,
            'disbursement_method' => $method,
        ]))
        ->assertUnprocessable();

    expect(SavingWithdrawal::count())->toBe(0);
})->with([null, 'transfer']);

it('tidak mencairkan lewat transfer bila penarikan tidak punya rekening tujuan', function () {
    PaymentMethod::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Tunai', 'type' => 'cash', 'is_active' => true]);
    $withdrawal = SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->savingAccount->id,
        'amount' => 25000,
        'status' => 'approved',
        'disbursement_method' => 'cash',
        'request_date' => now()->toDateString(),
    ]);
    $service = app(SavingWithdrawalService::class);

    expect(fn () => $service->disburse($withdrawal, ['disbursement_method' => 'transfer']))
        ->toThrow(RuntimeException::class, 'rekening');

    $service->disburse($withdrawal, ['disbursement_method' => 'cash']);

    expect((float) $this->savingAccount->fresh()->balance)->toBe(75000.0);
});
