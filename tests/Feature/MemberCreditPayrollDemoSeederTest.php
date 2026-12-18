<?php

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberCreditPayrollBatch;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\User;
use App\Services\MemberCreditService;
use Database\Seeders\MemberCreditPayrollDemoSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach ([
        ['1101', 'Kas', 'asset', 'debit'],
        ['1102', 'Bank', 'asset', 'debit'],
        ['1103', 'Piutang Usaha Gerai', 'asset', 'debit'],
        ['4101', 'Penjualan pada Anggota', 'revenue', 'credit'],
    ] as [$code, $name, $type, $normal]) {
        ChartOfAccount::create([
            'cooperative_id' => null, 'code' => $code, 'name' => $name, 'account_type' => $type, 'category' => 'Test',
            'normal_balance' => $normal, 'cash_flow_category' => 'operating', 'level' => 1, 'order' => 1, 'is_active' => true,
        ]);
    }

    $this->cooperative = Cooperative::create(['name' => 'Koperasi Seed', 'slug' => 'koperasi-seed', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
});

it('membuat semua kasus potong gaji dengan saldo yang konsisten', function () {
    $this->seed(MemberCreditPayrollDemoSeeder::class);

    $outstanding = fn (string $number): float => app(MemberCreditService::class)->outstandingTotal(Member::where('member_number', $number)->value('id'));
    $batch = fn (string $employer): MemberCreditPayrollBatch => MemberCreditPayrollBatch::where('employer_name', $employer)->sole();

    expect(MemberCreditPayrollBatch::count())->toBe(4)
        ->and($batch('Dinas Pendidikan')->status)->toBe('imported')
        ->and((float) $batch('Dinas Pendidikan')->total_deducted)->toBe(550000.0)
        ->and($batch('Puskesmas')->status)->toBe('imported')
        ->and((float) $batch('Puskesmas')->total_deducted)->toBe(800000.0)
        ->and($batch('RSUD')->status)->toBe('exported')
        ->and($batch('RSUD')->items)->toHaveCount(5)
        ->and($batch('Dinas Kesehatan')->status)->toBe('cancelled')
        ->and($batch('Dinas Kesehatan')->cancel_reason)->not->toBeEmpty();

    expect($outstanding('PGJ-01'))->toBe(0.0)   // terpotong penuh
        ->and($outstanding('PGJ-02'))->toBe(0.0)   // sebagian, lalu dilunasi putaran 2
        ->and($outstanding('PGJ-03'))->toBe(250000.0) // tidak pernah terpotong
        ->and($outstanding('PGJ-04'))->toBe(0.0)
        ->and($outstanding('PGJ-05'))->toBe(400000.0) // pelunasan dibatalkan
        ->and($outstanding('PGJ-06'))->toBe(0.0)
        ->and($outstanding('PGJ-09'))->toBe(200000.0) // bayar tunai setelah ekspor
        ->and($outstanding('PGJ-10'))->toBe(220000.0);

    expect(MemberReceivablePayment::where('status', 'cancelled')->count())->toBe(1)
        ->and(MemberReceivable::overdue()->count())->toBeGreaterThan(0);
});

it('dilewati bila dijalankan ulang', function () {
    $this->seed(MemberCreditPayrollDemoSeeder::class);
    $this->seed(MemberCreditPayrollDemoSeeder::class);

    expect(MemberCreditPayrollBatch::count())->toBe(4)->and(Member::where('member_number', 'like', 'PGJ-%')->count())->toBe(12);
});
