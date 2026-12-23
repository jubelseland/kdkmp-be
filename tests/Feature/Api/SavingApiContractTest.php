<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-contract-'.uniqid(),
        'name' => 'Koperasi Contract',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Contract',
        'member_number' => 'M-CONTRACT-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-CONTRACT',
        'minimum_amount' => 20000,
        'is_mandatory' => true,
        'is_withdrawable' => false,
        'description' => 'Simpanan wajib bulanan',
        'is_active' => true,
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->savingAccount = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $this->savingType->id,
        'account_number' => 'ACC-CONTRACT-1',
        'balance' => 50000,
        'total_deposits' => 50000,
        'total_withdrawals' => 0,
    ]);

    $this->transaction = SavingTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'saving_account_id' => $this->savingAccount->id,
        'payment_method_id' => $this->paymentMethod->id,
        'transaction_type' => 'wajib',
        'amount' => 20000,
        'balance_before' => 30000,
        'balance_after' => 50000,
        'confirmation_status' => 'confirmed',
        'reference_number' => 'TRXCONTRACT0001',
        'description' => 'Setoran uji',
        'transaction_date' => '2026-07-17',
    ]);

    $this->obligation = SavingObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $this->savingType->id,
        'period_year' => 2026,
        'period_month' => 7,
        'obligated_amount' => 20000,
        'paid_amount' => 0,
        'remaining_amount' => 20000,
        'status' => 'pending',
        'is_release' => true,
    ]);
});

it('mengunci kontrak daftar rekening tabungan', function () {
    $response = $this->actingAs($this->user)->getJson('/api/savings/accounts');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'accounts' => [
                    [
                        'id',
                        'account_number',
                        'balance',
                        'total_deposits',
                        'total_withdrawals',
                        'saving_type' => ['id', 'name', 'code', 'description'],
                        'cooperative' => ['id', 'name', 'code'],
                        'created_at',
                        'updated_at',
                    ],
                ],
                'total_accounts',
                'total_balance',
            ],
        ])
        ->assertJsonMissingPath('data.accounts.0.member')
        ->assertJsonMissingPath('data.accounts.0.saving_type.minimum_amount');
});

it('mengunci kontrak detail rekening tabungan', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/savings/accounts/'.$this->savingAccount->id);

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'id',
                'account_number',
                'balance',
                'total_deposits',
                'total_withdrawals',
                'saving_type' => [
                    'id',
                    'name',
                    'code',
                    'minimum_amount',
                    'is_mandatory',
                    'is_withdrawable',
                    'description',
                ],
                'cooperative' => [
                    'id',
                    'name',
                    'legal_number',
                    'address',
                    'phone',
                    'email',
                ],
                'recent_transactions' => [
                    [
                        'id',
                        'reference_number',
                        'transaction_type',
                        'amount',
                        'balance_after',
                        'confirmation_status',
                        'description',
                        'transaction_date',
                        'created_at',
                    ],
                ],
                'created_at',
                'updated_at',
            ],
        ])
        ->assertJsonPath('data.recent_transactions.0.transaction_date', '2026-07-17')
        ->assertJsonMissingPath('data.cooperative.code')
        ->assertJsonMissingPath('data.recent_transactions.0.balance_before');
});

it('mengunci kontrak total saldo', function () {
    $response = $this->actingAs($this->user)->getJson('/api/savings/total-balance');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'total_balance',
                'total_deposits',
                'total_withdrawals',
                'total_accounts',
                'balance_by_type',
                'member' => ['id', 'member_number', 'full_name'],
                'cooperative' => ['id', 'name'],
            ],
        ]);
});

it('mengunci kontrak daftar transaksi dengan meta.pagination dan links', function () {
    $response = $this->actingAs($this->user)->getJson('/api/savings/transactions');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'transactions' => [
                    [
                        'id',
                        'reference_number',
                        'transaction_type',
                        'amount',
                        'balance_after',
                        'confirmation_status',
                        'description',
                        'transaction_date',
                        'saving_account' => [
                            'id',
                            'account_number',
                            'saving_type' => ['name', 'code'],
                        ],
                        'payment_method' => ['id', 'name'],
                        'created_at',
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
            'links' => [
                'first',
                'last',
                'prev',
                'next',
            ],
        ])
        ->assertJsonPath('data.transactions.0.transaction_date', '2026-07-17')
        ->assertJsonMissingPath('data.transactions.0.balance_before')
        ->assertJsonMissingPath('data.transactions.0.transfer_proof')
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');
});

it('menyaring daftar transaksi berdasarkan search dan flow', function () {
    SavingTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'saving_account_id' => $this->savingAccount->id,
        'payment_method_id' => $this->paymentMethod->id,
        'transaction_type' => 'penarikan',
        'amount' => 5000,
        'balance_before' => 50000,
        'balance_after' => 45000,
        'confirmation_status' => 'confirmed',
        'reference_number' => 'TRXCONTRACTWD01',
        'description' => 'Penarikan uji',
        'transaction_date' => '2026-07-16',
    ]);

    $searchResponse = $this->actingAs($this->user)
        ->getJson('/api/savings/transactions?search=TRXCONTRACT0001');

    $searchResponse->assertSuccessful()
        ->assertJsonPath('meta.pagination.total', 1)
        ->assertJsonPath('data.transactions.0.reference_number', 'TRXCONTRACT0001');

    $withdrawalResponse = $this->actingAs($this->user)
        ->getJson('/api/savings/transactions?flow=withdrawal');

    $withdrawalResponse->assertSuccessful()
        ->assertJsonPath('meta.pagination.total', 1)
        ->assertJsonPath('data.transactions.0.transaction_type', 'penarikan');

    $depositResponse = $this->actingAs($this->user)
        ->getJson('/api/savings/transactions?flow=deposit');

    $depositResponse->assertSuccessful()
        ->assertJsonPath('meta.pagination.total', 1)
        ->assertJsonPath('data.transactions.0.transaction_type', 'wajib');
});

it('mengunci kontrak detail transaksi', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/savings/transactions/'.$this->transaction->id);

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'id',
                'reference_number',
                'transaction_type',
                'amount',
                'balance_before',
                'balance_after',
                'confirmation_status',
                'rejection_reason',
                'description',
                'transaction_date',
                'transfer_proof_url',
                'saving_account' => [
                    'id',
                    'account_number',
                    'saving_type' => ['id', 'name', 'code', 'description'],
                ],
                'payment_method' => ['id', 'name', 'description'],
                'member' => ['id', 'member_number', 'full_name'],
                'created_at',
                'updated_at',
            ],
        ])
        ->assertJsonPath('data.transaction_date', '2026-07-17')
        ->assertJsonMissingPath('data.transfer_proof')
        ->assertJsonMissingPath('data.payment_method.type');
});

it('mengunci kontrak daftar tagihan wajib', function () {
    $response = $this->actingAs($this->user)->getJson('/api/savings/obligations');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'obligations' => [
                    [
                        'id',
                        'period_year',
                        'period_month',
                        'period_display',
                        'obligated_amount',
                        'paid_amount',
                        'remaining_amount',
                        'status',
                        'paid_off_date',
                        'saving_type' => ['id', 'name', 'code', 'description'],
                        'created_at',
                        'updated_at',
                    ],
                ],
                'summary' => [
                    'total_obligations',
                    'total_obligated_amount',
                    'total_paid_amount',
                    'total_remaining_amount',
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
            'links' => [
                'first',
                'last',
                'prev',
                'next',
            ],
        ])
        ->assertJsonPath('data.obligations.0.period_display', 'Juli 2026')
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.obligations.0.saving_type.is_mandatory');
});

it('mengembalikan paid_off_date sebagai string tanggal Y-m-d', function () {
    $this->obligation->update([
        'status' => 'paid',
        'paid_amount' => 20000,
        'remaining_amount' => 0,
        'paid_off_date' => '2026-07-16',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/savings/obligations');

    $response->assertSuccessful()
        ->assertJsonPath('data.obligations.0.paid_off_date', '2026-07-16');
});

it('mengunci kontrak detail tagihan wajib', function () {
    SavingTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'saving_account_id' => $this->savingAccount->id,
        'saving_obligation_id' => $this->obligation->id,
        'payment_method_id' => $this->paymentMethod->id,
        'transaction_type' => 'wajib',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => 'pending',
        'reference_number' => 'TRXCONTRACTOBLG1',
        'description' => 'Pembayaran tagihan wajib',
        'transaction_date' => '2026-07-17',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson('/api/savings/obligations/'.$this->obligation->id);

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'id',
                'period_year',
                'period_month',
                'period_display',
                'obligated_amount',
                'paid_amount',
                'remaining_amount',
                'status',
                'paid_off_date',
                'saving_type' => [
                    'id',
                    'name',
                    'code',
                    'description',
                    'is_mandatory',
                    'is_withdrawable',
                ],
                'member' => ['id', 'member_number', 'full_name'],
                'transactions' => [
                    [
                        'id',
                        'reference_number',
                        'amount',
                        'confirmation_status',
                        'description',
                        'transaction_date',
                        'payment_method' => ['id', 'name'],
                        'created_at',
                    ],
                ],
                'created_at',
                'updated_at',
            ],
        ])
        ->assertJsonPath('data.period_display', 'Juli 2026')
        ->assertJsonPath('data.transactions.0.transaction_date', '2026-07-17');
});

it('mengunci kontrak daftar jenis simpanan dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/savings/types');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'saving_types' => [
                    [
                        'id',
                        'name',
                        'code',
                        'minimum_amount',
                        'is_mandatory',
                        'is_withdrawable',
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
            'links' => [
                'first',
                'last',
                'prev',
                'next',
            ],
        ])
        ->assertJsonMissingPath('pagination');

    expect($response->json('data.saving_types.0.created_at'))->toEndWith('Z');
});

it('menolak filter list saving yang tidak valid dengan validation_failed', function () {
    $this->actingAs($this->user)
        ->getJson('/api/savings/transactions?flow=invalid&per_page=0')
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['flow', 'per_page']);

    $this->actingAs($this->user)
        ->getJson('/api/savings/types?is_mandatory=bukan-boolean')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed');

    $this->actingAs($this->user)
        ->getJson('/api/savings/withdrawals?status=unknown')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['status']);
});

it('mengunci kontrak daftar penarikan dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/savings/withdrawals');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'withdrawals',
            ],
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                ],
            ],
            'links' => [
                'first',
                'last',
                'prev',
                'next',
            ],
        ])
        ->assertJsonMissingPath('pagination');
});

it('mengembalikan code stabil untuk transaksi yang tidak ditemukan', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/savings/transactions/999999');

    $response->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'saving.transaction_not_found');
});

it('mengembalikan code stabil untuk tagihan yang tidak ditemukan', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/savings/obligations/999999');

    $response->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'saving.obligation_not_found');
});

it('menjumlahkan ringkasan tagihan dari semua halaman, bukan hanya halaman yang tampil', function () {
    SavingObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $this->savingType->id,
        'period_year' => 2026,
        'period_month' => 8,
        'status' => 'pending',
        'is_release' => true,
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/savings/obligations?per_page=1');

    $response->assertSuccessful()
        ->assertJsonCount(1, 'data.obligations')
        ->assertJsonPath('data.summary.total_obligations', 2);

    expect((float) $response->json('data.summary.total_obligated_amount'))->toBe(40000.0)
        ->and((float) $response->json('data.summary.total_remaining_amount'))->toBe(40000.0);
});
