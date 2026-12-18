<?php

use App\Enums\CooperativeType;
use App\Enums\ShuResignedMemberPolicy;
use App\Models\Cooperative;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingType;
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
        'slug' => 'koperasi-shu-keluar-'.uniqid(),
        'name' => 'Koperasi SHU Keluar',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);
    $this->cooperative = $cooperative;

    $this->period = ShuPeriod::create([
        'cooperative_id' => $cooperative->id,
        'period_year' => 2025,
        'period_start_date' => '2025-01-01',
        'period_end_date' => '2025-12-31',
        'shu_amount' => 1_000_000,
        'status' => 'calculated',
    ]);

    $this->setting = ShuAllocationSetting::create([
        'cooperative_id' => $cooperative->id,
        'is_active' => true,
        'description' => 'Alokasi 2025',
    ]);

    foreach (['jasa_modal', 'jasa_usaha'] as $order => $code) {
        ShuAllocationItem::create([
            'shu_allocation_setting_id' => $this->setting->id,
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

    $savingType = SavingType::create(['cooperative_id' => $cooperative->id, 'name' => 'Simpanan Sukarela', 'code' => 'SUKA', 'minimum_amount' => 0, 'is_active' => true]);
    $loanType = LoanType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Pinjaman Uji',
        'code' => 'UJI',
        'min_amount' => 1000,
        'max_amount' => 10000000,
        'interest_rate' => 1,
        'admin_fee' => 0,
        'required_documents' => [],
        'is_active' => true,
    ]);

    // Setiap anggota punya simpanan dan pinjaman yang sama, sehingga hanya status yang membedakan bagiannya.
    $method = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $make = function (string $status, ?string $resignDate = null) use ($cooperative, $savingType, $loanType, $method): Member {
        $member = Member::create([
            'cooperative_id' => $cooperative->id,
            'full_name' => "Anggota {$status} ".uniqid(),
            'member_number' => 'M-'.uniqid(),
            'membership_status' => $status,
            'resign_date' => $resignDate,
            'phone' => '0812'.random_int(10000000, 99999999),
        ]);

        SavingAccount::updateOrCreate(
            ['member_id' => $member->id, 'saving_type_id' => $savingType->id],
            ['cooperative_id' => $cooperative->id, 'account_number' => 'SA-'.uniqid(), 'balance' => 1_000_000, 'total_deposits' => 1_000_000, 'total_withdrawals' => 0],
        );

        $loan = Loan::withoutEvents(fn () => Loan::create([
            'cooperative_id' => $cooperative->id,
            'member_id' => $member->id,
            'loan_type_id' => $loanType->id,
            'loan_number' => 'LOAN-'.uniqid(),
            'amount' => 1_000_000,
            'term_months' => 10,
            'interest_rate' => 1,
            'admin_fee' => 0,
            'total_loan_amount' => 1_100_000,
            'application_date' => '2025-03-01',
            'disbursement_date' => '2025-03-05',
            'purpose' => 'Uji',
            'status' => 'active',
        ]));

        LoanPayment::withoutEvents(fn () => LoanPayment::create([
            'cooperative_id' => $cooperative->id,
            'reference_number' => 'PAY-'.uniqid(),
            'loan_id' => $loan->id,
            'payment_method_id' => $method->id,
            'amount' => 210_000,
            'principal_payment' => 100_000,
            'interest_payment' => 10_000,
            'payment_date' => '2025-06-05',
            'status' => 'confirmed',
        ]));

        return $member;
    };

    $this->active = $make('active');
    $this->resignedDuring = $make('resigned', '2025-08-10');
    $this->resignedBefore = $make('resigned', '2024-06-01');
    $this->suspended = $make('suspended');

    $this->shares = function (ShuResignedMemberPolicy $policy): array {
        $this->setting->update(['resigned_member_policy' => $policy]);
        app(ShuDistributionService::class)->distributeShu($this->period->fresh());

        return ShuDistribution::query()->get()->mapWithKeys(fn (ShuDistribution $distribution): array => [
            $distribution->member_id => [(float) $distribution->jasa_modal_amount, (float) $distribution->jasa_usaha_amount],
        ])->all();
    };
});

it('secara bawaan anggota yang keluar tetap mendapat SHU', function (): void {
    expect($this->setting->refresh()->resigned_member_policy)->toBe(ShuResignedMemberPolicy::Include);
});

it('membagi Jasa Modal dan Jasa Usaha ke anggota aktif dan yang keluar selama atau sesudah periode', function (): void {
    $shares = ($this->shares)(ShuResignedMemberPolicy::Include);

    expect($shares)->toHaveCount(2)
        ->and($shares[$this->active->id])->toBe([250000.0, 250000.0])
        ->and($shares[$this->resignedDuring->id])->toBe([250000.0, 250000.0])
        ->and($shares)->not->toHaveKeys([$this->resignedBefore->id, $this->suspended->id]);
});

it('hanya membagi ke anggota aktif bila koperasi memilih tidak membayar anggota keluar', function (): void {
    $shares = ($this->shares)(ShuResignedMemberPolicy::Exclude);

    expect($shares)->toHaveCount(1)
        ->and($shares[$this->active->id])->toBe([500000.0, 500000.0]);
});

it('mencatat kebijakan yang dipakai pada aturan pembagian periode', function (): void {
    ($this->shares)(ShuResignedMemberPolicy::Exclude);

    expect($this->period->fresh()->distribution_rules['resigned_member_policy'])->toBe('exclude');
});
