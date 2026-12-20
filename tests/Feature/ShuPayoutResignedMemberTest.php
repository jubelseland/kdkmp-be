<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
use App\Models\User;
use App\Services\SavingWithdrawalService;
use App\Services\ShuPayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-bayar-shu-'.uniqid(),
        'name' => 'Koperasi Bayar SHU',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    foreach (require database_path('seeders/chart_of_accounts_data.php') as $account) {
        if (in_array($account['code'], ['2101', '2114', '2117', '1101'], true)) {
            ChartOfAccount::create([...$account, 'cooperative_id' => null]);
        }
    }
    PaymentMethod::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Tunai', 'type' => 'cash', 'is_active' => true]);

    $this->period = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id,
        'period_year' => 2025,
        'period_start_date' => '2025-01-01',
        'period_end_date' => '2025-12-31',
        'shu_amount' => 1_000_000,
        'status' => 'distributed',
    ]);

    $this->savingType = SavingType::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Simpanan Sukarela', 'code' => 'SUKA', 'minimum_amount' => 0, 'is_active' => true]);

    $this->distributionFor = function (string $status): ShuDistribution {
        $member = Member::create([
            'cooperative_id' => $this->cooperative->id,
            'full_name' => "Anggota {$status}",
            'member_number' => 'M-'.uniqid(),
            'membership_status' => $status,
            'phone' => '0812'.random_int(10000000, 99999999),
        ]);

        return ShuDistribution::create([
            'cooperative_id' => $this->cooperative->id,
            'shu_period_id' => $this->period->id,
            'member_id' => $member->id,
            'jasa_modal_amount' => 100000,
            'jasa_usaha_amount' => 50000,
            'total_amount' => 150000,
            'status' => 'approved',
        ]);
    };
});

it('membuat penarikan siap cair ketika SHU dibayarkan ke anggota yang sudah keluar', function (): void {
    $distribution = ($this->distributionFor)('resigned');
    $bank = MemberBankAccount::create([
        'member_id' => $distribution->member_id,
        'bank_name' => 'Bank Uji',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota resigned',
        'is_primary' => true,
        'is_active' => true,
    ]);

    app(ShuPayoutService::class)->pay($distribution, $this->user->id);

    $account = SavingAccount::query()->where('member_id', $distribution->member_id)->firstOrFail();
    $withdrawal = SavingWithdrawal::query()->where('member_id', $distribution->member_id)->firstOrFail();

    expect($distribution->fresh()->status)->toBe('paid')
        ->and((float) $account->balance)->toBe(150000.0)
        ->and($withdrawal->only(['status', 'reason', 'member_bank_account_id']))->toEqual([
            'status' => 'approved',
            'reason' => SavingWithdrawal::RESIGNATION_SHU_REASON,
            'member_bank_account_id' => $bank->id,
        ])
        ->and((float) $withdrawal->amount)->toBe(150000.0)
        ->and($withdrawal->isFromResignation())->toBeTrue();

    app(SavingWithdrawalService::class)->disburse($withdrawal, ['disbursement_method' => 'cash'], $this->user->id);

    expect((float) $account->fresh()->balance)->toBe(0.0)
        ->and($withdrawal->fresh()->status)->toBe('disbursed');
});

it('tetap memasukkan SHU anggota aktif ke simpanan sukarela tanpa penarikan', function (): void {
    $distribution = ($this->distributionFor)('active');

    app(ShuPayoutService::class)->pay($distribution, $this->user->id);

    expect((float) SavingAccount::query()->where('member_id', $distribution->member_id)->value('balance'))->toBe(150000.0)
        ->and(SavingWithdrawal::query()->count())->toBe(0);
});

it('tidak membolehkan penarikan SHU anggota keluar dibatalkan', function (): void {
    $distribution = ($this->distributionFor)('resigned');
    app(ShuPayoutService::class)->pay($distribution, $this->user->id);
    $withdrawal = SavingWithdrawal::query()->firstOrFail();

    expect(fn () => app(SavingWithdrawalService::class)->reject($withdrawal, 'Salah', $this->user->id))
        ->toThrow(RuntimeException::class);
});

it('menjurnal pencairan SHU ke simpanan sebagai Debit 2117 Kredit 2101 tanpa kas atau bank', function (): void {
    $distribution = ($this->distributionFor)('active');

    $result = app(ShuPayoutService::class)->pay($distribution, $this->user->id);

    $journals = JournalEntry::query()
        ->where('reference_type', SavingTransaction::class)
        ->where('reference_id', $result['transaction']->id)
        ->with('details.chartOfAccount')
        ->get();

    expect($journals)->toHaveCount(1);

    $lines = $journals->first()->details->mapWithKeys(fn ($detail) => [
        $detail->chartOfAccount->code => [(float) $detail->debit_amount, (float) $detail->credit_amount],
    ])->all();

    expect($lines)->toBe([
        '2117' => [150000.0, 0.0],
        '2101' => [0.0, 150000.0],
    ]);
});
