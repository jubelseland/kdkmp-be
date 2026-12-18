<?php

use App\Enums\CooperativeType;
use App\Exceptions\LoanOperationException;
use App\Filament\Resources\Loans\Pages\CreateLoan;
use App\Filament\Resources\Loans\Pages\LoanCollectibilityReport;
use App\Filament\Resources\LoanTypes\Pages\CreateLoanType;
use App\Models\Cooperative;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Models\User;
use App\Services\LoanApplicationService;
use App\Services\LoanCollectibilityService;
use App\Services\LoanPaymentService;
use App\Services\NotificationService;
use App\Services\Settlement\LoanPaymentSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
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

it('mengirim pengingat angsuran H-3 dan H+1 sekali saja per hari', function (): void {
    $ctx = makeActiveLoanWithSchedules(3);
    $memberUser = User::factory()->create(['cooperative_id' => $ctx['cooperative']->id]);
    $ctx['member']->update(['user_id' => $memberUser->id]);

    $ctx['schedules'][0]->update(['due_date' => now()->addDays(3)->toDateString()]);
    $ctx['schedules'][1]->update(['due_date' => now()->subDay()->toDateString(), 'status' => 'overdue']);
    $ctx['schedules'][2]->update(['due_date' => now()->addDays(10)->toDateString()]);

    $this->artisan('loan:send-installment-reminders')->assertSuccessful();
    $this->artisan('loan:send-installment-reminders')->assertSuccessful();

    $bodies = $memberUser->notifications()->get()->pluck('data.body');

    expect($bodies)->toHaveCount(2)
        ->and($bodies->filter(fn ($body) => str_contains($body, '3 hari lagi')))->toHaveCount(1)
        ->and($bodies->filter(fn ($body) => str_contains($body, 'telah lewat jatuh tempo')))->toHaveCount(1);
});

it('tidak mengirim pengingat untuk angsuran lunas atau pinjaman yang tidak aktif', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $memberUser = User::factory()->create(['cooperative_id' => $ctx['cooperative']->id]);
    $ctx['member']->update(['user_id' => $memberUser->id]);

    $ctx['schedules'][0]->update(['due_date' => now()->addDays(3)->toDateString(), 'status' => 'paid']);
    $ctx['schedules'][1]->update(['due_date' => now()->addDays(3)->toDateString()]);
    $ctx['loan']->update(['status' => 'completed']);

    $this->artisan('loan:send-installment-reminders')->assertSuccessful();

    expect($memberUser->notifications()->count())->toBe(0);
});

it('mengirim WhatsApp hanya bila diaktifkan lewat konfigurasi', function (): void {
    Http::fake(['*' => Http::response(['status' => true], 200)]);
    config(['services.fonnte.api_token' => 'token-test', 'services.fonnte.base_url' => 'https://api.fonnte.test']);

    $ctx = makeActiveLoanWithSchedules(1);
    $ctx['member']->update(['phone' => '081234567890']);
    $ctx['schedules'][0]->update(['due_date' => now()->addDays(3)->toDateString()]);

    config(['services.fonnte.loan_reminders' => false]);
    $this->artisan('loan:send-installment-reminders')->assertSuccessful();
    Http::assertNothingSent();

    Cache::flush();
    config(['services.fonnte.loan_reminders' => true]);
    $this->artisan('loan:send-installment-reminders')->assertSuccessful();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/send')
        && $request['target'] === '6281234567890'
        && str_contains($request['message'], '3 hari lagi'));
});

it('mengklasifikasikan kolektibilitas, sisa pokok, penyisihan, dan rasio NPL', function (): void {
    $service = app(LoanCollectibilityService::class);

    expect($service->classify(0)['key'])->toBe('lancar')
        ->and($service->classify(30)['key'])->toBe('lancar')
        ->and($service->classify(31)['key'])->toBe('kurang_lancar')
        ->and($service->classify(61)['key'])->toBe('diragukan')
        ->and($service->classify(91)['key'])->toBe('macet')
        ->and($service->minDaysLate('kurang_lancar'))->toBe(31)
        ->and($service->minDaysLate('macet'))->toBe(91);

    $ctx = makeActiveLoanWithSchedules(2);
    // Angsuran 1 terlambat 45 hari (kurang lancar), angsuran 2 belum jatuh tempo.
    $ctx['schedules'][0]->update(['due_date' => now()->subDays(45)->toDateString(), 'status' => 'overdue']);

    $summary = $service->summary($ctx['cooperative']->id);

    // Sisa pokok = 2 x 100.000; kurang lancar => penyisihan 10%.
    expect($summary['total_loans'])->toBe(1)
        ->and($summary['total_outstanding'])->toBe(200000.0)
        ->and($summary['levels']['kurang_lancar']['loans'])->toBe(1)
        ->and($summary['total_provision'])->toBe(20000.0)
        ->and($summary['npl_ratio'])->toBe(100.0);
});

it('tidak memasukkan pinjaman lunas atau tanpa angsuran terlambat sebagai bermasalah', function (): void {
    $service = app(LoanCollectibilityService::class);

    $ctx = makeActiveLoanWithSchedules(2);
    $summary = $service->summary($ctx['cooperative']->id);

    expect($summary['levels']['lancar']['loans'])->toBe(1)
        ->and($summary['npl_ratio'])->toBe(0.0)
        ->and($summary['total_provision'])->toBe(1000.0);

    $ctx['loan']->loanSchedules()->update(['status' => 'paid']);

    expect($service->summary($ctx['cooperative']->id)['total_loans'])->toBe(0);
});

it('memberi tahu admin saat jurnal otomatis pinjaman gagal dibuat', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    Permission::findOrCreate('receive_admin_notifications', 'web');

    setPermissionsTeamId($ctx['cooperative']->id);

    $admin = User::factory()->create(['cooperative_id' => $ctx['cooperative']->id]);
    $admin->givePermissionTo('receive_admin_notifications');
    $other = User::factory()->create(['cooperative_id' => $ctx['cooperative']->id]);

    NotificationService::notifyAdminsLoanJournalFailed($ctx['cooperative']->id, 'pencairan pinjaman', 'LOAN-X');

    expect($admin->notifications()->where('data->title', 'Jurnal Otomatis Pinjaman Gagal')->count())->toBe(1)
        ->and($other->notifications()->count())->toBe(0);
});

it('merender halaman laporan kolektibilitas pinjaman beserta datanya', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $ctx['schedules'][0]->update(['due_date' => now()->subDays(100)->toDateString(), 'status' => 'overdue']);

    $this->actingAs(User::factory()->ops()->create());
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    Filament\Facades\Filament::setTenant($ctx['cooperative'], isQuiet: true);

    Livewire\Livewire::test(LoanCollectibilityReport::class)
        ->assertSuccessful()
        ->assertSee('Anggota Guard')
        ->assertSee('Macet')
        ->assertSee('Rasio NPL 100,00%');
});

it('mewajibkan angsuran dibayar berurutan', function (): void {
    $ctx = makeActiveLoanWithSchedules(3);

    $pay = fn (int $index) => app(LoanPaymentService::class)->store($ctx['member'], $ctx['user'], $ctx['loan']->id, [
        'schedule_id' => $ctx['schedules'][$index]->id,
        'amount' => 102000,
        'payment_method_id' => $ctx['method']->id,
    ]);

    try {
        $pay(1);
        $this->fail('Pembayaran angsuran ke-2 seharusnya ditolak.');
    } catch (LoanOperationException $e) {
        expect($e->errorCode)->toBe('loan.previous_installment_unpaid');
    }

    // Angsuran ke-1 masih menunggu konfirmasi: angsuran ke-2 tetap belum boleh.
    makePendingPayment($ctx, $ctx['schedules'][0]);
    expect(fn () => $pay(1))->toThrow(LoanOperationException::class);

    app(LoanPaymentSettlementService::class)->confirm(
        LoanPayment::query()->where('loan_schedule_id', $ctx['schedules'][0]->id)->firstOrFail(),
        $ctx['user']->id,
    );

    $result = $pay(1);

    expect($result['payment']->loan_schedule_id)->toBe($ctx['schedules'][1]->id);
});

it('membatasi tenor sesuai jenis pinjaman', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $ctx['loan']->loanType->update(['min_term_months' => 6, 'max_term_months' => 12]);

    $estimate = fn (int $term) => app(LoanApplicationService::class)->estimate($ctx['member'], [
        'loan_type_id' => $ctx['loan']->loan_type_id,
        'amount' => 500000,
        'term_months' => $term,
    ]);

    foreach ([3, 24] as $invalidTerm) {
        try {
            $estimate($invalidTerm);
            $this->fail("Tenor {$invalidTerm} seharusnya ditolak.");
        } catch (LoanOperationException $e) {
            expect($e->errorCode)->toBe('loan.term_out_of_range');
        }
    }

    expect($estimate(6)['loan_details']['term_months'])->toBe(6)
        ->and($estimate(12)['loan_details']['term_months'])->toBe(12);
});

it('membatasi plafon berdasarkan kelipatan simpanan hanya bila diaktifkan', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    // Pinjaman berjalan memakai sisa pokok Rp 100.000.

    $savingType = SavingType::create([
        'cooperative_id' => $ctx['cooperative']->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SS'.uniqid(),
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);
    SavingAccount::create([
        'cooperative_id' => $ctx['cooperative']->id,
        'member_id' => $ctx['member']->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'SA-'.uniqid(),
        'balance' => 200000,
    ]);

    $estimate = fn (int $amount) => app(LoanApplicationService::class)->estimate($ctx['member'], [
        'loan_type_id' => $ctx['loan']->loan_type_id,
        'amount' => $amount,
        'term_months' => 6,
    ]);

    // Nonaktif (null): tidak ada pembatasan selain min/max jenis pinjaman.
    expect($estimate(1000000)['loan_details']['amount'])->toBe(1000000.0);

    // Aktif 3x: batas = 600.000, pinjaman berjalan 100.000 => maksimal tambahan 500.000.
    $ctx['loan']->loanType->update(['max_savings_multiplier' => 3]);

    expect($estimate(500000)['loan_details']['amount'])->toBe(500000.0);

    try {
        $estimate(500001);
        $this->fail('Pengajuan melebihi plafon seharusnya ditolak.');
    } catch (LoanOperationException $e) {
        expect($e->errorCode)->toBe('loan.exceeds_savings_limit');
    }
});

it('menampilkan field batas tenor dan plafon pada form jenis pinjaman dan membuka form pinjaman', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);

    $this->actingAs(User::factory()->ops()->create());
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    Filament\Facades\Filament::setTenant($ctx['cooperative'], isQuiet: true);

    Livewire\Livewire::test(CreateLoanType::class)
        ->assertSuccessful()
        ->assertFormFieldExists('min_term_months')
        ->assertFormFieldExists('max_term_months')
        ->assertFormFieldExists('max_savings_multiplier');

    Livewire\Livewire::test(CreateLoan::class)
        ->assertSuccessful();
});
