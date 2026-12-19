<?php

use App\Enums\CooperativeType;
use App\Exceptions\LoanOperationException;
use App\Exports\LoanCollectibilityExport;
use App\Filament\Resources\LoanPayments\Pages\ListLoanPayments;
use App\Filament\Resources\Loans\Pages\CreateLoan;
use App\Filament\Resources\Loans\Pages\ListLoans;
use App\Filament\Resources\Loans\Pages\LoanCollectibilityReport;
use App\Filament\Resources\Loans\Pages\ViewLoan;
use App\Filament\Resources\Loans\Widgets\LoanCollectibilityStats;
use App\Filament\Resources\LoanSchedules\Pages\ListLoanSchedules;
use App\Filament\Resources\LoanTypes\LoanTypeResource;
use App\Filament\Resources\LoanTypes\Pages\CreateLoanType;
use App\Filament\Resources\LoanTypes\Pages\ListLoanTypes;
use App\Filament\Resources\LoanTypes\Schemas\LoanTypeForm;
use App\Filament\Resources\SavingTypes\Pages\ListSavingTypes;
use App\Filament\Resources\SavingTypes\SavingTypeResource;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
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
use App\Services\AutoJournalService;
use App\Services\LoanAdminService;
use App\Services\LoanApplicationService;
use App\Services\LoanCollectibilityService;
use App\Services\LoanPaymentService;
use App\Services\NotificationService;
use App\Services\Settlement\LoanPaymentSettlementService;
use App\Support\LoanStatusPresenter;
use Filament\Actions\Testing\TestAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Support\Exceptions\Halt;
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
        ->assertSeeLivewire(LoanCollectibilityStats::class);

    Livewire\Livewire::test(LoanCollectibilityStats::class)
        ->assertSee('Rasio NPL')
        ->assertSee('100,00%')
        ->assertSee('Penyisihan (PPAP)')
        ->assertSee('Macet');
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

function makeProvisionAccounts(): void
{
    foreach ([
        ['1110', 'Penyisihan Pinjaman Tak Tertagih', 'asset', 'credit'],
        ['5214', 'Beban Penyisihan Pinjaman Tak Tertagih', 'expense', 'debit'],
    ] as [$code, $name, $type, $normal]) {
        ChartOfAccount::create([
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'category' => 'Uji',
            'normal_balance' => $normal,
            'level' => 1,
            'order' => 1,
            'is_active' => true,
            'is_locked' => false,
        ]);
    }
}

it('membuat jurnal draft PPAP dari kebutuhan penyisihan: beban 5214 didebit, penyisihan 1110 dikredit', function (): void {
    makeProvisionAccounts();
    $ctx = makeActiveLoanWithSchedules();
    $ctx['schedules'][0]->update(['due_date' => now()->subDays(100)->toDateString(), 'status' => 'overdue']);

    $this->artisan('loan:post-provision-journals')->assertSuccessful();

    $journal = JournalEntry::query()->where('reference_type', 'loan_provision')->firstOrFail();
    $details = $journal->details()->with('chartOfAccount')->get();

    expect($journal->status)->toBe('draft')
        ->and($journal->journal_type)->toBe('adjusting')
        ->and((float) $details->firstWhere('chartOfAccount.code', '5214')->debit_amount)->toBe(200000.0)
        ->and((float) $details->firstWhere('chartOfAccount.code', '1110')->credit_amount)->toBe(200000.0);
});

it('tidak membuat jurnal PPAP ganda pada tanggal yang sama atau bila tidak ada selisih', function (): void {
    makeProvisionAccounts();
    $ctx = makeActiveLoanWithSchedules();
    $cooperativeId = $ctx['cooperative']->id;

    expect(AutoJournalService::createLoanProvisionAdjustment($cooperativeId, 0.0))->toBeNull();

    $first = AutoJournalService::createLoanProvisionAdjustment($cooperativeId, 200000.0);
    $second = AutoJournalService::createLoanProvisionAdjustment($cooperativeId, 300000.0);

    expect($first)->not->toBeNull()
        ->and($second)->toBeNull()
        ->and(JournalEntry::query()->where('reference_type', 'loan_provision')->count())->toBe(1);
});

it('hanya menjurnal selisih PPAP bulan berikutnya dan membalik bila kebutuhan turun', function (): void {
    makeProvisionAccounts();
    $ctx = makeActiveLoanWithSchedules();
    $cooperativeId = $ctx['cooperative']->id;

    AutoJournalService::createLoanProvisionAdjustment($cooperativeId, 200000.0, now()->subMonth()->toDateString());
    $increase = AutoJournalService::createLoanProvisionAdjustment($cooperativeId, 250000.0, now()->subDays(10)->toDateString());
    $decrease = AutoJournalService::createLoanProvisionAdjustment($cooperativeId, 100000.0, now()->toDateString());

    expect((float) $increase->details()->sum('debit_amount'))->toBe(50000.0)
        ->and((float) $decrease->details()->sum('debit_amount'))->toBe(150000.0)
        ->and($decrease->details()->with('chartOfAccount')->get()->firstWhere('debit_amount', '>', 0)->chartOfAccount->code)->toBe('1110');
});

it('mengekspor laporan kolektibilitas ke Excel dengan ringkasan dan daftar pinjaman', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $ctx['schedules'][0]->update(['due_date' => now()->subDays(100)->toDateString(), 'status' => 'overdue']);

    [$summary, $loans] = (new LoanCollectibilityExport($ctx['cooperative']->id, app(LoanCollectibilityService::class)))->sheets();

    $summaryRows = collect($summary->array());
    $loanRows = $loans->array();

    expect($summaryRows->firstWhere(0, 'Macet'))->toBe(['Macet', 1, 200000.0, 200000.0])
        ->and($summaryRows->firstWhere(0, 'Rasio NPL (%)')[1])->toBe(100.0)
        ->and($loanRows)->toHaveCount(1)
        ->and($loanRows[0][0])->toBe('LOAN-GUARD-'.substr($ctx['loan']->loan_number, 11))
        ->and($loanRows[0][1])->toBe('Anggota Guard')
        ->and($loanRows[0][4])->toBe('Macet')
        ->and($loanRows[0][5])->toBe(200000.0);

    $this->actingAs(User::factory()->ops()->create());
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    Filament\Facades\Filament::setTenant($ctx['cooperative'], isQuiet: true);

    Livewire\Livewire::test(LoanCollectibilityReport::class)
        ->callAction('exportExcel')
        ->assertFileDownloaded();
});

function openLoanAdminPanel(array $ctx): void
{
    test()->actingAs(User::factory()->ops()->create());
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    Filament\Facades\Filament::setTenant($ctx['cooperative'], isQuiet: true);
}

it('menampilkan status macet dan membuka daftar pinjaman di tab menunggu bila ada pengajuan', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $ctx['loan']->update(['status' => 'defaulted']);
    openLoanAdminPanel($ctx);

    expect(LoanStatusPresenter::label('defaulted'))->toBe('Macet')
        ->and(LoanStatusPresenter::options())->toHaveKey('defaulted');

    $page = Livewire\Livewire::test(ListLoans::class)
        ->assertSet('activeTab', 'all')
        ->set('activeTab', 'defaulted')
        ->assertCanSeeTableRecords([$ctx['loan']]);

    $ctx['loan']->replicate(['loan_number'])->fill(['loan_number' => 'LN-PEND-'.uniqid(), 'status' => 'pending'])->save();

    Livewire\Livewire::test(ListLoans::class)
        ->assertSet('activeTab', 'pending');
});

it('menghitung angsuran bulanan di detail pinjaman dari pokok dan bunga', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $ctx['loan']->update(['amount' => 100000, 'term_months' => 1, 'interest_rate' => 2]);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(ViewLoan::class, ['record' => $ctx['loan']->id])
        ->assertSee('102.000');
});

it('menampilkan tagihan jadwal dan modal persetujuan pembayaran yang informatif', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $payment = makePendingPayment($ctx, $ctx['schedules'][0]);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(ListLoanSchedules::class)
        ->assertTableColumnExists('amount_due')
        ->assertCanSeeTableRecords($ctx['schedules']);

    $component = Livewire\Livewire::test(ListLoanPayments::class)
        ->assertSet('activeTab', 'pending')
        ->mountTableAction('approve_payment', $payment);

    expect($component->instance()->getMountedAction()->getModalDescription())
        ->toContain('Anggota Guard')
        ->toContain('angsuran ke-1');
});

it('menyetujui pembayaran terpilih secara massal', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $payment = makePendingPayment($ctx, $ctx['schedules'][0]);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(ListLoanPayments::class)
        ->callTableBulkAction('approve_payments', [$payment]);

    expect($payment->refresh()->status)->toBe('confirmed');
});

it('mengekspor jadwal angsuran dengan jatuh tempo ke depan tanpa terikat tab', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(ListLoanSchedules::class)
        ->set('activeTab', 'paid')
        ->callAction('export_excel', ['due_date_start' => now()->addMonth()->toDateString(), 'due_date_end' => now()->addMonths(3)->toDateString()])
        ->assertHasNoActionErrors()
        ->assertFileDownloaded();
});

it('mengunci hapus pinjaman berjalan dan pembayaran terkonfirmasi, termasuk lewat hapus massal', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $payment = makePendingPayment($ctx, $ctx['schedules'][0]);
    openLoanAdminPanel($ctx);

    expect($ctx['loan']->isDeletionLocked())->toBeTrue()
        ->and($payment->isDeletionLocked())->toBeFalse();

    $payment->update(['status' => 'confirmed']);
    expect($payment->isDeletionLocked())->toBeTrue();

    $pending = $ctx['loan']->replicate(['loan_number'])->fill(['loan_number' => 'LN-DEL-'.uniqid(), 'status' => 'pending']);
    $pending->save();
    expect($pending->isDeletionLocked())->toBeFalse();

    Livewire\Livewire::test(ListLoans::class)
        ->set('activeTab', 'all')
        ->callTableBulkAction('delete', [$ctx['loan'], $pending]);

    expect($ctx['loan']->fresh()->trashed())->toBeFalse()
        ->and($pending->fresh()->trashed())->toBeTrue();
});

it('menolak pengajuan admin yang melebihi plafon simpanan', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $ctx['loan']->loanType->update(['max_savings_multiplier' => 1]);
    openLoanAdminPanel($ctx);

    $page = Livewire\Livewire::test(CreateLoan::class);

    $reflection = new ReflectionMethod($page->instance(), 'mutateFormDataBeforeCreate');
    $reflection->setAccessible(true);

    expect(fn () => $reflection->invoke($page->instance(), [
        'member_id' => $ctx['member']->id,
        'loan_type_id' => $ctx['loan']->loan_type_id,
        'amount' => 999999999,
    ]))->toThrow(Halt::class);
});

it('menampilkan kolom lama terlambat dan menyaring pinjaman yang menunggak', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $ctx['schedules'][0]->update(['due_date' => now()->subDays(10)->toDateString(), 'status' => 'overdue']);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(ListLoans::class)
        ->set('activeTab', 'all')
        ->assertTableColumnStateSet('overdue_days', 10, $ctx['loan'])
        ->filterTable('overdue', true)
        ->assertCanSeeTableRecords([$ctx['loan']]);
});

it('menampilkan tenor dan plafon, menonaktifkan dengan konfirmasi, dan mengunci hapus jenis yang dipakai', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $used = $ctx['loan']->loanType;
    $used->update(['min_term_months' => 3, 'max_term_months' => 12, 'max_savings_multiplier' => 3]);

    $free = LoanType::create([
        'cooperative_id' => $ctx['cooperative']->id,
        'name' => 'Pinjaman Kosong',
        'required_documents' => [],
        'code' => 'KSG-'.uniqid(),
        'min_amount' => 100000,
        'max_amount' => 1000000,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'penalty_rate' => 1,
        'is_active' => true,
    ]);
    openLoanAdminPanel($ctx);

    expect($used->isDeletionLocked())->toBeTrue()
        ->and($free->isDeletionLocked())->toBeFalse();

    $page = Livewire\Livewire::test(ListLoanTypes::class)
        ->assertTableColumnStateSet('term_range', '3–12 bulan', $used)
        ->assertTableColumnStateSet('term_range', 'Bebas', $free)
        ->assertTableActionHidden('delete', $used)
        ->assertTableActionVisible('delete', $free);

    $modal = Livewire\Livewire::test(ListLoanTypes::class)
        ->mountTableAction('deactivate', $used);
    expect($modal->instance()->getMountedAction()->getModalDescription())->toContain('1 pinjaman');

    $page->callTableAction('deactivate', $used);
    expect($used->fresh()->is_active)->toBeFalse();

    $page->callTableAction('delete', $free);
    expect($free->fresh()->trashed())->toBeTrue();
});

it('menolak jumlah maksimum jenis pinjaman yang lebih kecil dari minimum', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(CreateLoanType::class)
        ->fillForm([
            'name' => 'Salah',
            'code' => 'SLH',
            'min_amount' => 500000,
            'max_amount' => 100000,
            'interest_rate' => 1,
            'admin_fee' => 0,
            'provision_fee_type' => 'nominal',
            'provision_fee_value' => 0,
            'other_fee_type' => 'nominal',
            'other_fee_value' => 0,
            'penalty_rate' => 1,
        ])
        ->call('create')
        ->assertHasFormErrors(['max_amount' => 'gte']);
});

it('menyimpan kode jenis pinjaman huruf besar, menolak nama ganda, dan menampilkan simulasi', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $existing = $ctx['loan']->loanType;
    openLoanAdminPanel($ctx);

    $payload = fn (string $name, string $code): array => [
        'name' => $name,
        'code' => $code,
        'min_amount' => 100000,
        'max_amount' => 5000000,
        'interest_rate' => 1.5,
        'admin_fee' => 10000,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 0,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 0,
        'penalty_rate' => 1,
    ];

    Livewire\Livewire::test(CreateLoanType::class)
        ->fillForm($payload($existing->name, 'ZZ1'))
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);

    Livewire\Livewire::test(CreateLoanType::class)
        ->fillForm($payload('Pinjaman Baru', 'abc'))
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    expect(LoanType::where('name', 'Pinjaman Baru')->value('code'))->toBe('ABC');

    $values = ['interest_rate' => '1,5', 'min_amount' => '100.000', 'max_amount' => '5.000.000', 'admin_fee' => '10.000', 'provision_fee_type' => 'nominal', 'provision_fee_value' => '0', 'other_fee_type' => 'nominal', 'other_fee_value' => '0'];
    $html = (string) LoanTypeForm::simulation(fn (string $field): mixed => $values[$field] ?? null);

    expect($html)->toContain('5.000.000')->toContain('Diterima anggota')->toContain('4.990.000');
});

it('membuka form jenis pinjaman dan jenis simpanan sebagai halaman, bukan modal', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(ListLoanTypes::class)
        ->assertActionHasUrl('create', LoanTypeResource::getUrl('create'))
        ->assertTableActionHasUrl('edit', LoanTypeResource::getUrl('edit', ['record' => $ctx['loan']->loanType]), $ctx['loan']->loanType);

    Livewire\Livewire::test(ListSavingTypes::class)
        ->assertActionHasUrl('create', SavingTypeResource::getUrl('create'));
});

it('menukar jenis biaya provisi antara nominal dan persen lewat tombol di kolom isian', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    openLoanAdminPanel($ctx);

    $page = Livewire\Livewire::test(CreateLoanType::class)
        ->fillForm(['provision_fee_type' => 'nominal', 'provision_fee_value' => 10000])
        ->assertFormFieldExists('provision_fee_value')
        ->callAction(TestAction::make('toggle_provision_fee_type')->schemaComponent('provision_fee_value', schema: 'form'))
        ->assertSet('data.provision_fee_type', 'percentage')
        ->assertSet('data.provision_fee_value', null);

    $page->callAction(TestAction::make('toggle_provision_fee_type')->schemaComponent('provision_fee_value', schema: 'form'))
        ->assertSet('data.provision_fee_type', 'nominal');
});

it('menghitung biaya administrasi persen dari pokok pada estimasi dan pengajuan', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $type = $ctx['loan']->loanType;
    $type->update(['admin_fee' => 2, 'admin_fee_type' => 'percentage', 'max_amount' => 5000000, 'min_amount' => 100000]);

    $service = app(LoanApplicationService::class);
    $estimate = $service->estimate($ctx['member'], ['loan_type_id' => $type->id, 'amount' => 1000000, 'term_months' => 6]);

    expect($estimate['loan_details']['admin_fee'])->toBe(20000.0)
        ->and($estimate['loan_details']['amount_received'])->toBe(980000.0)
        ->and($estimate['loan_type']['admin_fee_type'])->toBe('percentage')
        ->and($type->adminFeeFor(500000))->toBe(10000.0)
        ->and($type->admin_fee_formatted)->toBe('2%');

    $type->update(['admin_fee' => 15000, 'admin_fee_type' => 'nominal']);
    expect($type->fresh()->adminFeeFor(1000000))->toBe(15000.0);
});

it('menukar jenis biaya administrasi dan menyimpannya pada jenis pinjaman', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(CreateLoanType::class)
        ->fillForm(['admin_fee_type' => 'nominal', 'admin_fee' => 10000])
        ->callAction(TestAction::make('toggle_admin_fee_type')->schemaComponent('admin_fee', schema: 'form'))
        ->assertSet('data.admin_fee_type', 'percentage')
        ->fillForm([
            'name' => 'Admin Persen', 'code' => 'adp', 'min_amount' => 100000, 'max_amount' => 5000000,
            'interest_rate' => 1, 'admin_fee' => 1.5, 'provision_fee_type' => 'nominal', 'provision_fee_value' => 0,
            'other_fee_type' => 'nominal', 'other_fee_value' => 0, 'penalty_rate' => 1,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $saved = LoanType::where('name', 'Admin Persen')->first();
    expect($saved->admin_fee_type)->toBe('percentage')
        ->and((float) $saved->admin_fee)->toBe(1.5);
});

function makePendingLoanForApproval(array $ctx, float $amount = 1500000): Loan
{
    $ctx['loan']->loanType->update(['min_amount' => 100000, 'max_amount' => 20000000, 'admin_fee' => 2, 'admin_fee_type' => 'percentage']);

    return Loan::create([
        'cooperative_id' => $ctx['cooperative']->id,
        'member_id' => $ctx['member']->id,
        'loan_type_id' => $ctx['loan']->loan_type_id,
        'member_bank_account_id' => $ctx['loan']->member_bank_account_id,
        'loan_number' => 'LN-APR-'.uniqid(),
        'amount' => $amount,
        'requested_amount' => $amount,
        'interest_rate' => 1,
        'admin_fee' => $amount * 0.02,
        'term_months' => 10,
        'total_loan_amount' => $amount * 1.1,
        'status' => 'pending',
        'application_date' => now()->toDateString(),
        'purpose' => 'Usaha',
    ]);
}

it('menyetujui pinjaman dengan koreksi jumlah dan menghitung ulang biaya serta total', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $loan = makePendingLoanForApproval($ctx, 1500000);

    $approved = app(LoanAdminService::class)->approve($loan, 1000000.0, 'Sesuai kemampuan bayar');

    expect($approved->status)->toBe('approved')
        ->and((float) $approved->amount)->toBe(1000000.0)
        ->and((float) $approved->requested_amount)->toBe(1500000.0)
        ->and((float) $approved->admin_fee)->toBe(20000.0)
        ->and((float) $approved->total_loan_amount)->toBe(1100000.0)
        ->and($approved->notes)->toBe('Sesuai kemampuan bayar')
        ->and($approved->isAmountCorrected())->toBeTrue();
});

it('menyetujui tanpa koreksi bila jumlah tidak diubah, dan menolak koreksi yang tidak sah', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $service = app(LoanAdminService::class);

    $same = $service->approve(makePendingLoanForApproval($ctx, 1500000), 1500000.0);
    expect((float) $same->amount)->toBe(1500000.0)->and($same->isAmountCorrected())->toBeFalse();

    foreach ([1600000.0, 50000.0, 0.0] as $invalid) {
        $pending = makePendingLoanForApproval($ctx, 1500000);
        expect(fn () => $service->approve($pending, $invalid))->toThrow(RuntimeException::class);
        expect($pending->fresh()->status)->toBe('pending');
    }
});

it('menyetujui lewat aksi admin dengan jumlah disetujui dan menampilkan jumlah diajukan', function (): void {
    $ctx = makeActiveLoanWithSchedules(1);
    $loan = makePendingLoanForApproval($ctx, 1500000);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(ListLoans::class)
        ->set('activeTab', 'pending')
        ->mountTableAction('approve', $loan)
        ->assertTableActionDataSet(['approved_amount' => 1500000.0])
        ->setTableActionData(['approved_amount' => 1000000, 'notes' => 'Koreksi'])
        ->callMountedTableAction();

    $loan->refresh();
    expect($loan->status)->toBe('approved')
        ->and((float) $loan->amount)->toBe(1000000.0)
        ->and((float) $loan->requested_amount)->toBe(1500000.0);

    Livewire\Livewire::test(ViewLoan::class, ['record' => $loan->id])
        ->assertSee('Jumlah Diajukan')
        ->assertSee('Jumlah Disetujui');
});

it('menampilkan dokumen jaminan lewat proxy /media, bukan URL internal S3', function () {
    config(['filesystems.disks.s3-proxy.url' => 'https://app.test/media']);

    $entry = ImageEntry::make('collateral_file')
        ->disk('s3-proxy')
        ->visibility('public')
        ->checkFileExistence(false);

    expect($entry->getImageUrl('collateral-files/a.png'))
        ->toBe('https://app.test/media/collateral-files/a.png');
});

it('mengelompokkan kolektibilitas pinjaman per kualitas', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    $ctx['schedules'][0]->update(['due_date' => now()->subDays(100)->toDateString(), 'status' => 'overdue']);
    openLoanAdminPanel($ctx);

    Livewire\Livewire::test(LoanCollectibilityReport::class)
        ->set('tableGrouping', 'collectibility')
        ->assertSuccessful()
        ->assertSee('Macet');
});

it('mengelompokkan pengajuan pinjaman per jenis dan bulan', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    openLoanAdminPanel($ctx);

    foreach (['loanType.name', 'application_month'] as $group) {
        Livewire\Livewire::test(ListLoans::class)
            ->set('activeTab', 'all')
            ->set('tableGrouping', $group)
            ->assertSuccessful()
            ->assertSee($ctx['loan']->loan_number);
    }
});

it('mengelompokkan jadwal angsuran per pinjaman dan bulan dengan total tagihan', function (): void {
    $ctx = makeActiveLoanWithSchedules(2);
    openLoanAdminPanel($ctx);

    foreach (['loan_id', 'due_month'] as $group) {
        Livewire\Livewire::test(ListLoanSchedules::class)
            ->set('tableGrouping', $group)
            ->assertSuccessful()
            ->assertSee('Angsuran ke-1')
            ->assertSee('Total tagihan');
    }
});
