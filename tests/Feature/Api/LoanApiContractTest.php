<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Database\LazyLoadingViolationException;

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-loan-'.uniqid(),
        'name' => 'Koperasi Loan',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Anggota Loan',
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Loan',
        'member_number' => 'M-LOAN-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->loanType = LoanType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Pinjaman Modal Usaha',
        'code' => 'PMU',
        'min_amount' => 1000000,
        'max_amount' => 10000000,
        'interest_rate' => 2,
        'admin_fee' => 50000,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 0,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 0,
        'penalty_rate' => 1,
        'required_documents' => [],
        'description' => 'Pinjaman usaha',
        'is_active' => true,
    ]);

    $this->bankAccount = MemberBankAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota Loan',
        'is_active' => true,
        'is_primary' => true,
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->loan = Loan::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'loan_type_id' => $this->loanType->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'loan_number' => 'LOAN-CONTRACT-001',
        'amount' => 1200000,
        'interest_rate' => 2,
        'admin_fee' => 50000,
        'provision_fee' => 0,
        'other_fee' => 0,
        'term_months' => 12,
        'total_loan_amount' => 1488000,
        'status' => 'pending',
        'application_date' => '2026-07-20',
        'purpose' => 'Modal usaha',
    ]);

    $this->activeLoan = Loan::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'loan_type_id' => $this->loanType->id,
        'member_bank_account_id' => $this->bankAccount->id,
        'loan_number' => 'LOAN-CONTRACT-002',
        'amount' => 1200000,
        'interest_rate' => 2,
        'admin_fee' => 50000,
        'provision_fee' => 0,
        'other_fee' => 0,
        'term_months' => 12,
        'total_loan_amount' => 1488000,
        'status' => 'active',
        'application_date' => '2026-06-01',
        'approval_date' => '2026-06-02',
        'disbursement_date' => '2026-06-03',
        'purpose' => 'Modal usaha aktif',
    ]);

    $this->schedule = LoanSchedule::create([
        'cooperative_id' => $this->cooperative->id,
        'loan_id' => $this->activeLoan->id,
        'installment_number' => 1,
        'due_date' => '2026-07-03',
        'principal_amount' => 100000,
        'interest_amount' => 24000,
        'total_amount' => 124000,
        'paid_amount' => 0,
        'remaining_amount' => 124000,
        'status' => 'pending',
        'penalty_fee' => 0,
        'penalty_paid' => 0,
        'penalty_remaining' => 0,
    ]);
});

it('mengunci kontrak daftar jenis pinjaman dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/loan-types');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'data' => [
                'loan_types' => [
                    [
                        'id',
                        'name',
                        'code',
                        'min_amount',
                        'max_amount',
                        'interest_rate',
                        'interest_rate_percentage',
                        'admin_fee',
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

    expect($response->json('data.loan_types.0.created_at'))->toEndWith('Z');
    expect($response->json('data.loan_types.0.interest_rate'))->toBe(0.02);
    expect($response->json('data.loan_types.0.interest_rate_percentage'))->toBe(2);
});

it('mengembalikan code loan.type_not_found untuk jenis pinjaman tidak ada', function () {
    $response = $this->actingAs($this->user)->getJson('/api/loan-types/999999');

    $response->assertNotFound()
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'loan.type_not_found');
});

it('mengunci kontrak daftar pinjaman dengan meta.pagination tanpa N+1', function () {
    $this->withoutExceptionHandling();

    try {
        $response = $this->actingAs($this->user)->getJson('/api/loans');
    } catch (LazyLoadingViolationException $e) {
        $this->fail('Lazy loading terdeteksi pada daftar pinjaman: '.$e->getMessage());
    }

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'loans' => [
                    [
                        'id',
                        'loan_number',
                        'amount',
                        'interest_rate',
                        'status',
                        'application_date',
                        'loan_type' => ['id', 'name', 'code'],
                        'created_at',
                    ],
                ],
            ],
            'meta' => ['pagination' => ['current_page', 'per_page', 'total']],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonPath('data.loans.0.application_date', '2026-07-20')
        ->assertJsonMissingPath('pagination');

    expect($response->json('data.loans.0.interest_rate'))->toBe(2)
        ->and($response->json('data.loans.0.created_at'))->toEndWith('Z');
});

it('mengunci kontrak detail pinjaman dengan interest_rate desimal', function () {
    $response = $this->actingAs($this->user)->getJson('/api/loans/'.$this->loan->id);

    $response->assertSuccessful()
        ->assertJsonPath('data.loan_number', 'LOAN-CONTRACT-001')
        ->assertJsonPath('data.application_date', '2026-07-20')
        ->assertJsonPath('data.interest_rate', 0.02)
        ->assertJsonStructure([
            'data' => [
                'id',
                'loan_number',
                'loan_type' => ['id', 'name', 'code', 'description'],
                'amount',
                'term_months',
                'interest_rate',
                'member_bank_account' => ['id', 'bank_name', 'account_number'],
                'status',
                'loan_schedules',
            ],
        ]);
});

it('mengembalikan code loan.not_found untuk detail pinjaman tidak ada', function () {
    $response = $this->actingAs($this->user)->getJson('/api/loans/999999');

    $response->assertNotFound()
        ->assertJsonPath('code', 'loan.not_found');
});

it('menghitung estimasi pinjaman', function () {
    $response = $this->actingAs($this->user)->getJson('/api/loans/estimate?'.http_build_query([
        'loan_type_id' => $this->loanType->id,
        'amount' => 1200000,
        'term_months' => 12,
    ]));

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'loan_type' => ['id', 'name', 'code', 'interest_rate', 'admin_fee'],
                'loan_details' => [
                    'amount',
                    'term_months',
                    'monthly_payment',
                    'total_payment',
                    'amount_received',
                ],
                'schedules' => [
                    ['installment_number', 'due_date', 'principal_amount', 'interest_amount', 'total_amount'],
                ],
            ],
        ])
        ->assertJsonPath('data.loan_details.amount', 1200000)
        ->assertJsonPath('data.loan_details.term_months', 12);

    expect($response->json('data.schedules'))->toHaveCount(12);
});

it('membatalkan pengajuan pinjaman pending', function () {
    $response = $this->actingAs($this->user)->putJson('/api/loans/'.$this->loan->id.'/cancel');

    $response->assertSuccessful()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.loan_number', 'LOAN-CONTRACT-001');

    expect($response->json('data.cancelled_at'))->toEndWith('Z');
    $this->assertDatabaseHas('loans', [
        'id' => $this->loan->id,
        'status' => 'cancelled',
    ]);
});

it('mengunci kontrak daftar jadwal angsuran dengan meta.pagination', function () {
    $response = $this->actingAs($this->user)->getJson('/api/loans/'.$this->activeLoan->id.'/schedules');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'loan' => [
                    'id',
                    'loan_number',
                    'amount',
                    'term_months',
                    'status',
                    'member' => ['id', 'name', 'member_number'],
                    'loan_type' => ['id', 'name', 'code'],
                ],
                'schedules' => [
                    [
                        'id',
                        'installment_number',
                        'due_date',
                        'principal_amount',
                        'interest_amount',
                        'total_amount',
                        'status',
                        'paid_at',
                        'created_at',
                    ],
                ],
            ],
            'meta' => ['pagination' => ['current_page', 'per_page', 'total']],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonPath('data.schedules.0.due_date', '2026-07-03')
        ->assertJsonMissingPath('pagination');

    expect($response->json('data.schedules.0.created_at'))->toEndWith('Z');
});

it('mengunci kontrak detail jadwal angsuran', function () {
    $response = $this->actingAs($this->user)->getJson(
        '/api/loans/'.$this->activeLoan->id.'/schedules/'.$this->schedule->id
    );

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'loan' => ['id', 'loan_number', 'amount', 'term_months', 'status'],
                'schedule' => [
                    'id',
                    'installment_number',
                    'due_date',
                    'principal_amount',
                    'status',
                    'paid_at',
                ],
                'payments',
            ],
        ])
        ->assertJsonPath('data.schedule.due_date', '2026-07-03')
        ->assertJsonMissingPath('data.loan.member');
});

it('mengunci kontrak daftar pembayaran dengan meta.pagination', function () {
    LoanPayment::create([
        'cooperative_id' => $this->cooperative->id,
        'reference_number' => 'PAY-CONTRACT-001',
        'loan_id' => $this->activeLoan->id,
        'loan_schedule_id' => $this->schedule->id,
        'payment_method_id' => $this->paymentMethod->id,
        'amount' => 124000,
        'principal_payment' => 0,
        'interest_payment' => 0,
        'late_fee_payment' => 0,
        'payment_date' => '2026-07-03',
        'status' => 'pending',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/loans/'.$this->activeLoan->id.'/payments');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'data' => [
                'loan' => ['id', 'loan_number', 'member', 'loan_type'],
                'payments' => [
                    [
                        'id',
                        'reference_number',
                        'amount',
                        'payment_method' => ['id', 'name'],
                        'status',
                        'payment_date',
                        'schedule' => ['id', 'installment_number', 'due_date', 'total_amount'],
                        'created_at',
                    ],
                ],
            ],
            'meta' => ['pagination' => ['current_page', 'per_page', 'total']],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonPath('data.payments.0.payment_date', '2026-07-03')
        ->assertJsonPath('data.payments.0.reference_number', 'PAY-CONTRACT-001')
        ->assertJsonMissingPath('pagination');

    expect($response->json('data.payments.0.created_at'))->toEndWith('Z');
});

it('membuat pembayaran angsuran dan mengunci kontrak response', function () {
    $response = $this->actingAs($this->user)->postJson('/api/loans/'.$this->activeLoan->id.'/payments', [
        'schedule_id' => $this->schedule->id,
        'amount' => 124000,
        'payment_method_id' => $this->paymentMethod->id,
        'payment_date' => '2026-07-10',
    ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonStructure([
            'data' => [
                'payment' => ['id', 'reference_number', 'amount', 'status', 'payment_date', 'created_at'],
                'schedule' => ['id', 'installment_number', 'due_date', 'total_amount', 'remaining_amount', 'status'],
            ],
        ])
        ->assertJsonPath('data.payment.amount', 124000)
        ->assertJsonPath('data.payment.status', 'pending')
        ->assertJsonPath('data.payment.payment_date', '2026-07-10');

    expect($response->json('data.payment.created_at'))->toEndWith('Z');
    $this->assertDatabaseHas('loan_payments', [
        'loan_id' => $this->activeLoan->id,
        'loan_schedule_id' => $this->schedule->id,
        'amount' => 124000,
        'status' => 'pending',
    ]);
});

it('mengembalikan code loan.payment_amount_mismatch bila jumlah tidak sesuai', function () {
    $response = $this->actingAs($this->user)->postJson('/api/loans/'.$this->activeLoan->id.'/payments', [
        'schedule_id' => $this->schedule->id,
        'amount' => 1000,
        'payment_method_id' => $this->paymentMethod->id,
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('code', 'loan.payment_amount_mismatch');
});
