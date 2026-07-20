<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramPackage;
use App\Models\ProgramTransaction;
use App\Models\ProgramType;
use App\Models\User;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-program-'.uniqid(),
        'name' => 'Koperasi Program',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Program',
        'member_number' => 'M-PROGRAM-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->programType = ProgramType::create([
        'code' => 'UMROH-CONTRACT',
        'name' => 'Umroh',
        'description' => 'Program umroh',
        'icon' => null,
        'is_active' => true,
    ]);

    $this->package = ProgramPackage::create([
        'cooperative_id' => $this->cooperative->id,
        'program_type_id' => $this->programType->id,
        'partner_id' => null,
        'name' => 'Paket Umroh Dasar',
        'description' => 'Paket uji kontrak',
        'price' => 30000000,
        'images' => null,
        'is_active' => true,
    ]);

    $this->account = ProgramAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'program_package_id' => $this->package->id,
        'program_package_variant_id' => null,
        'account_number' => 'PROG-CONTRACT-1',
        'target_amount' => 30000000,
        'tenor_months' => 12,
        'monthly_deposit' => 2500000,
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-01',
        'balance' => 2500000,
        'status' => 'saving',
    ]);

    $this->obligation = ProgramObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'program_account_id' => $this->account->id,
        'installment_number' => 1,
        'period_year' => 2026,
        'period_month' => 7,
        'obligated_amount' => 2500000,
        'paid_amount' => 0,
        'remaining_amount' => 2500000,
        'due_date' => '2026-07-31',
        'status' => 'pending',
    ]);

    $this->transaction = ProgramTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'program_account_id' => $this->account->id,
        'program_obligation_id' => $this->obligation->id,
        'reference_number' => 'PROGTRX0001',
        'transaction_type' => 'deposit',
        'amount' => 2500000,
        'balance_before' => 0,
        'balance_after' => 2500000,
        'payment_method_id' => null,
        'confirmation_status' => 'confirmed',
        'description' => 'Setoran uji',
        'transaction_date' => '2026-07-17',
    ]);
});

it('mengunci kontrak daftar jenis program dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/program-types');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'program_types' => [
                    [
                        'id',
                        'code',
                        'name',
                        'description',
                        'icon',
                        'is_active',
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
            'links' => [
                'first',
                'last',
                'prev',
                'next',
            ],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');
});

it('mengunci kontrak daftar paket program dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/program-packages');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'data' => [
                'packages' => [
                    [
                        'id',
                        'name',
                        'description',
                        'price',
                        'images',
                        'is_active',
                        'program_type' => ['id', 'code', 'name'],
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
            'links' => [
                'first',
                'last',
                'prev',
                'next',
            ],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.packages.0.variants');
});

it('mengunci kontrak daftar rekening program dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/program-accounts');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'data' => [
                'accounts' => [
                    [
                        'id',
                        'account_number',
                        'status',
                        'target_amount',
                        'balance',
                        'remaining_amount',
                        'progress_percentage',
                        'tenor_months',
                        'monthly_deposit',
                        'start_date',
                        'end_date',
                        'program_package' => [
                            'id',
                            'name',
                            'program_type' => ['id', 'code', 'name'],
                        ],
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
        ->assertJsonPath('data.accounts.0.start_date', '2026-01-01')
        ->assertJsonPath('data.accounts.0.end_date', '2026-12-01')
        ->assertJsonMissingPath('pagination');

    expect($response->json('data.accounts.0.created_at'))->toEndWith('Z');
});

it('mengunci kontrak daftar kewajiban program dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id.'/obligations');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'obligations' => [
                    [
                        'id',
                        'installment_number',
                        'period_label',
                        'period_year',
                        'period_month',
                        'obligated_amount',
                        'paid_amount',
                        'remaining_amount',
                        'due_date',
                        'status',
                        'is_overdue',
                        'paid_off_date',
                        'created_at',
                        'updated_at',
                    ],
                ],
                'summary' => [
                    'total',
                    'paid',
                    'pending',
                    'overdue',
                    'total_obligated',
                    'total_paid',
                    'total_remaining',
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
        ->assertJsonPath('data.obligations.0.due_date', '2026-07-31')
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.obligations.0.transactions');
});
it('mengunci kontrak daftar transaksi program dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id.'/transactions');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'transactions' => [
                    [
                        'id',
                        'reference_number',
                        'transaction_type',
                        'amount',
                        'confirmation_status',
                        'transaction_date',
                    ],
                ],
                'summary',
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
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.transactions.0.balance_before')
        ->assertJsonMissingPath('data.transactions.0.transfer_proof')
        ->assertJsonMissingPath('data.transactions.0.transfer_proof_url');
});

it('mengunci kontrak detail rekening, kewajiban, dan transaksi', function () {
    $accountResponse = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id);

    $accountResponse->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'id',
                'account_number',
                'statistics' => ['paid_obligations', 'total_obligations', 'next_installment_number'],
                'program_package' => ['id', 'name'],
                'recent_transactions',
            ],
        ]);

    $obligationResponse = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id.'/obligations/'.$this->obligation->id);

    $obligationResponse->assertSuccessful()
        ->assertJsonPath('data.due_date', '2026-07-31')
        ->assertJsonStructure(['data' => ['transactions']]);

    $transactionResponse = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id.'/transactions/'.$this->transaction->id);

    $transactionResponse->assertSuccessful()
        ->assertJsonPath('data.transaction_date', '2026-07-17')
        ->assertJsonStructure([
            'data' => [
                'balance_before',
                'balance_after',
                'transfer_proof_url',
            ],
        ])
        ->assertJsonMissingPath('data.transfer_proof');

    $dashboardResponse = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id.'/dashboard');

    $dashboardResponse->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'account',
                'statistics',
                'current_obligation',
                'upcoming_obligations',
                'recent_transactions',
            ],
        ]);

    $summaryResponse = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id.'/summary');

    $summaryResponse->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'account_number',
                'status',
                'target_amount',
                'balance',
                'remaining_amount',
                'progress_percentage',
                'next_obligation',
            ],
        ]);
});

it('mengunci code error paket dan rekening tidak ditemukan', function () {
    $packageResponse = $this->actingAs($this->user)
        ->getJson('/api/program-packages/999999');

    $packageResponse->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'program.package_not_found')
        ->assertJsonMissingPath('errors');

    $accountResponse = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/999999');

    $accountResponse->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'program.account_not_found')
        ->assertJsonMissingPath('errors');

    $obligationResponse = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id.'/obligations/999999');

    $obligationResponse->assertNotFound()
        ->assertJsonPath('code', 'program.obligation_not_found');

    $transactionResponse = $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id.'/transactions/999999');

    $transactionResponse->assertNotFound()
        ->assertJsonPath('code', 'program.transaction_not_found');
});

it('menolak filter list program yang tidak valid dengan validation_failed', function () {
    $this->actingAs($this->user)
        ->getJson('/api/program-accounts?status=invalid&per_page=0')
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['status', 'per_page']);

    $this->actingAs($this->user)
        ->getJson('/api/program-accounts/'.$this->account->id.'/transactions?flow=x&confirmation_status=wrong')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['confirmation_status']);

    $this->actingAs($this->user)
        ->getJson('/api/program-packages?per_page=0')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonValidationErrors(['per_page']);
});
