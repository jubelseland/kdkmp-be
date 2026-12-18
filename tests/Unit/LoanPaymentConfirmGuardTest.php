<?php

use App\Enums\CooperativeType;
use App\Exceptions\LoanOperationException;
use App\Models\Cooperative;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\LoanPaymentService;
use App\Services\Settlement\LoanPaymentSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * @return array{cooperative: Cooperative, user: User, member: Member, loan: Loan, schedules: list<LoanSchedule>, method: PaymentMethod}
 */
function makeActiveLoanWithSchedules(int $installments = 2): array
{
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-loan-guard-'.$suffix,
        'name' => 'Koperasi Loan Guard',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Guard',
        'member_number' => 'M-LG-'.$suffix,
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $loanType = LoanType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Pinjaman Usaha',
        'code' => 'PG-'.$suffix,
        'min_amount' => 100000,
        'max_amount' => 5000000,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 0,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 0,
        'penalty_rate' => 0,
        'required_documents' => [],
        'is_active' => true,
    ]);

    $bank = MemberBankAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'bank_name' => 'BRI',
        'account_number' => '123',
        'account_holder_name' => 'Anggota',
        'is_active' => true,
        'is_primary' => true,
    ]);

    $method = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $loan = Loan::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'loan_type_id' => $loanType->id,
        'member_bank_account_id' => $bank->id,
        'loan_number' => 'LOAN-GUARD-'.$suffix,
        'amount' => 100000 * $installments,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'term_months' => $installments,
        'total_loan_amount' => 102000 * $installments,
        'status' => 'active',
        'application_date' => now()->toDateString(),
        'purpose' => 'Usaha',
    ]);

    $schedules = [];
    for ($i = 1; $i <= $installments; $i++) {
        $schedules[] = LoanSchedule::create([
            'cooperative_id' => $cooperative->id,
            'loan_id' => $loan->id,
            'installment_number' => $i,
            'due_date' => now()->addMonths($i)->toDateString(),
            'principal_amount' => 100000,
            'interest_amount' => 2000,
            'total_amount' => 102000,
            'paid_amount' => 0,
            'remaining_amount' => 102000,
            'status' => 'pending',
            'penalty_fee' => 0,
            'penalty_paid' => 0,
            'penalty_remaining' => 0,
        ]);
    }

    return compact('cooperative', 'user', 'member', 'loan', 'schedules', 'method');
}

function makePendingPayment(array $ctx, LoanSchedule $schedule): LoanPayment
{
    return LoanPayment::withoutEvents(fn () => LoanPayment::create([
        'cooperative_id' => $ctx['cooperative']->id,
        'reference_number' => 'LP-'.uniqid(),
        'loan_id' => $ctx['loan']->id,
        'loan_schedule_id' => $schedule->id,
        'payment_method_id' => $ctx['method']->id,
        'amount' => $schedule->total_amount,
        'principal_payment' => 0,
        'interest_payment' => 0,
        'late_fee_payment' => 0,
        'payment_date' => now()->toDateString(),
        'status' => 'pending',
    ]));
}

it('menyelesaikan pinjaman otomatis saat angsuran terakhir dikonfirmasi', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $service = app(LoanPaymentSettlementService::class);

    $service->confirm(makePendingPayment($ctx, $ctx['schedules'][0]), $ctx['user']->id);
    expect($ctx['loan']->refresh()->status)->toBe('active');

    $service->confirm(makePendingPayment($ctx, $ctx['schedules'][1]), $ctx['user']->id);
    expect($ctx['loan']->refresh()->status)->toBe('completed');
});

it('menolak konfirmasi pembayaran untuk jadwal yang sudah lunas', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $service = app(LoanPaymentSettlementService::class);

    $first = makePendingPayment($ctx, $ctx['schedules'][0]);
    $duplicate = makePendingPayment($ctx, $ctx['schedules'][0]);

    $service->confirm($first, $ctx['user']->id);

    expect(fn () => $service->confirm($duplicate, $ctx['user']->id))
        ->toThrow(RuntimeException::class);

    expect($duplicate->refresh()->status)->toBe('pending')
        ->and((float) $ctx['schedules'][0]->refresh()->paid_amount)->toBe(102000.0);
});

it('menolak pembayaran baru bila sudah ada pembayaran pending untuk angsuran yang sama', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    makePendingPayment($ctx, $ctx['schedules'][0]);

    expect(fn () => app(LoanPaymentService::class)->store(
        $ctx['member'],
        $ctx['user'],
        $ctx['loan']->id,
        [
            'schedule_id' => $ctx['schedules'][0]->id,
            'amount' => 102000,
            'payment_method_id' => $ctx['method']->id,
        ],
    ))->toThrow(LoanOperationException::class);

    expect(LoanPayment::query()->where('loan_schedule_id', $ctx['schedules'][0]->id)->count())->toBe(1);
});

it('menandai angsuran terlambat dan menghitung denda per bulan keterlambatan', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $ctx['loan']->loanType->update(['penalty_rate' => 2]);

    $late = $ctx['schedules'][0];
    $late->update(['due_date' => now()->subDays(45)->toDateString()]);

    $this->artisan('loan:update-overdue-schedules')->assertSuccessful();

    $late->refresh();

    // 45 hari => 2 bulan; denda = 102.000 x 2% x 2
    expect($late->status)->toBe('overdue')
        ->and((float) $late->penalty_fee)->toBe(4080.0)
        ->and((float) $late->penalty_remaining)->toBe(4080.0)
        ->and($ctx['schedules'][1]->refresh()->status)->toBe('pending')
        ->and($ctx['loan']->refresh()->status)->toBe('active');
});

it('menyatakan pinjaman macet setelah melewati batas hari dan tetap bisa dibayar sampai lunas', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $ctx['schedules'][0]->update(['due_date' => now()->subDays(100)->toDateString()]);

    $this->artisan('loan:update-overdue-schedules')->assertSuccessful();

    expect($ctx['loan']->refresh()->status)->toBe('defaulted');

    app(LoanPaymentSettlementService::class)->confirm(
        makePendingPayment($ctx, $ctx['schedules'][0]->refresh()),
        $ctx['user']->id,
    );

    expect($ctx['loan']->refresh()->status)->toBe('completed');
});

it('tidak menyentuh angsuran yang belum jatuh tempo atau sudah lunas', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $ctx['schedules'][0]->update(['due_date' => now()->subDays(10)->toDateString(), 'status' => 'paid']);

    $this->artisan('loan:update-overdue-schedules')->assertSuccessful();

    expect($ctx['schedules'][0]->refresh()->status)->toBe('paid')
        ->and($ctx['schedules'][1]->refresh()->status)->toBe('pending')
        ->and($ctx['loan']->refresh()->status)->toBe('active');
});

it('menagih denda bersama angsuran dan mencatatnya sebagai pembayaran denda saat dikonfirmasi', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $schedule = $ctx['schedules'][0];
    $schedule->update(['status' => 'overdue', 'penalty_fee' => 4080, 'penalty_remaining' => 4080]);

    expect(fn () => app(LoanPaymentService::class)->store($ctx['member'], $ctx['user'], $ctx['loan']->id, [
        'schedule_id' => $schedule->id,
        'amount' => 102000,
        'payment_method_id' => $ctx['method']->id,
    ]))->toThrow(LoanOperationException::class, '106.080');

    expect($schedule->refresh()->amount_due)->toBe(106080.0);

    $payment = LoanPayment::withoutEvents(fn () => LoanPayment::create([
        'cooperative_id' => $ctx['cooperative']->id,
        'reference_number' => 'LP-'.uniqid(),
        'loan_id' => $ctx['loan']->id,
        'loan_schedule_id' => $schedule->id,
        'payment_method_id' => $ctx['method']->id,
        'amount' => 106080,
        'late_fee_payment' => 4080,
        'payment_date' => now()->toDateString(),
        'status' => 'pending',
    ]));

    app(LoanPaymentSettlementService::class)->confirm($payment, $ctx['user']->id);

    $schedule->refresh();

    expect((float) $payment->refresh()->late_fee_payment)->toBe(4080.0)
        ->and((float) $payment->principal_payment)->toBe(100000.0)
        ->and((float) $schedule->paid_amount)->toBe(102000.0)
        ->and((float) $schedule->remaining_amount)->toBe(0.0)
        ->and((float) $schedule->penalty_paid)->toBe(4080.0)
        ->and((float) $schedule->penalty_remaining)->toBe(0.0)
        ->and($schedule->status)->toBe('paid');
});
