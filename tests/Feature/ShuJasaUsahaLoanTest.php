<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Loan;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\ShuAllocationItem;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use App\Models\ShuDistribution;
use App\Models\ShuPeriod;
use App\Services\ShuDistributionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-shu-pinjaman-'.uniqid(),
        'name' => 'Koperasi SHU Pinjaman',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->period = ShuPeriod::create([
        'cooperative_id' => $cooperative->id,
        'period_year' => 2025,
        'period_start_date' => '2025-01-01',
        'period_end_date' => '2025-12-31',
        'shu_amount' => 1_000_000,
        'status' => 'calculated',
    ]);

    $setting = ShuAllocationSetting::create([
        'cooperative_id' => $cooperative->id,
        'is_active' => true,
    ]);

    foreach (['jasa_modal', 'jasa_usaha'] as $order => $code) {
        ShuAllocationItem::create([
            'shu_allocation_setting_id' => $setting->id,
            'shu_allocation_type_id' => ShuAllocationType::create([
                'cooperative_id' => null,
                'name' => $code,
                'code' => $code,
                'allocation_type' => 'wajib',
                'order' => $order + 1,
            ])->id,
            'is_active' => true,
            'percentage' => 50,
            'order' => $order + 1,
        ]);
    }

    $loanType = LoanType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Pinjaman Uji',
        'code' => 'PU'.uniqid(),
        'interest_rate' => 1,
        'min_amount' => 100000,
        'max_amount' => 10000000,
        'admin_fee' => 0,
        'required_documents' => [],
        'min_tenor_months' => 1,
        'max_tenor_months' => 12,
        'is_active' => true,
    ]);

    $this->borrow = function (string $status, int $amount, ?string $disbursedOn = '2025-06-01') use ($cooperative, $loanType): Member {
        $member = Member::create([
            'cooperative_id' => $cooperative->id,
            'full_name' => 'Peminjam '.uniqid(),
            'member_number' => 'M-'.uniqid(),
            'membership_status' => 'active',
            'phone' => '0812'.random_int(10000000, 99999999),
        ]);

        Loan::withoutEvents(fn () => Loan::create([
            'cooperative_id' => $cooperative->id,
            'member_id' => $member->id,
            'loan_type_id' => $loanType->id,
            'loan_number' => 'LN-'.uniqid(),
            'amount' => $amount,
            'interest_rate' => 1,
            'admin_fee' => 0,
            'term_months' => 12,
            'total_loan_amount' => $amount,
            'status' => $status,
            'application_date' => '2025-05-01',
            'disbursement_date' => $disbursedOn,
        ]));

        return $member;
    };

    $this->jasaUsaha = fn (Member $member): float => (float) ShuDistribution::query()
        ->where('member_id', $member->id)
        ->value('jasa_usaha_amount');
});

it('menghitung pinjaman yang berjalan maupun sudah lunas dalam jasa usaha', function (): void {
    $active = ($this->borrow)('active', 3_000_000);
    $completed = ($this->borrow)('completed', 1_000_000);

    app(ShuDistributionService::class)->distributeShu($this->period);

    expect(($this->jasaUsaha)($active))->toBe(375000.0)
        ->and(($this->jasaUsaha)($completed))->toBe(125000.0);
});

it('mengabaikan pinjaman yang belum cair, macet, atau dicairkan di luar periode', function (): void {
    $counted = ($this->borrow)('active', 1_000_000);
    $approved = ($this->borrow)('approved', 1_000_000, null);
    $defaulted = ($this->borrow)('defaulted', 1_000_000);
    $lastYear = ($this->borrow)('completed', 1_000_000, '2024-06-01');

    app(ShuDistributionService::class)->distributeShu($this->period);

    expect(($this->jasaUsaha)($counted))->toBe(500000.0)
        ->and(($this->jasaUsaha)($approved))->toBe(0.0)
        ->and(($this->jasaUsaha)($defaulted))->toBe(0.0)
        ->and(($this->jasaUsaha)($lastYear))->toBe(0.0);
});
