<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Exceptions\SavingOperationException;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingType;
use App\Services\SavingObligationBulkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    Notification::fake();
});

function bulkObligationSetup(bool $withAutoGenerateType = true, bool $withMember = true, bool $withAccount = true): array
{
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-bulk-ob-'.uniqid(),
        'name' => 'Koperasi Bulk Obligation',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $savingType = null;
    if ($withAutoGenerateType) {
        $savingType = SavingType::create([
            'cooperative_id' => $cooperative->id,
            'name' => 'Simpanan Wajib',
            'code' => 'WAJIB-'.uniqid(),
            'minimum_amount' => 25000,
            'is_active' => true,
            'is_auto_generate_monthly' => true,
        ]);
    }

    $member = null;
    if ($withMember) {
        $member = Member::create([
            'cooperative_id' => $cooperative->id,
            'full_name' => 'Anggota Bulk',
            'member_number' => 'M-BULK-'.uniqid(),
            'membership_status' => 'active',
            'phone' => '081234567890',
        ]);
    }

    if ($withAccount && $member && $savingType) {
        SavingAccount::create([
            'cooperative_id' => $cooperative->id,
            'member_id' => $member->id,
            'saving_type_id' => $savingType->id,
            'account_number' => 'ACC-BULK-'.uniqid(),
            'balance' => 0,
            'total_deposits' => 0,
            'total_withdrawals' => 0,
        ]);
    }

    return compact('cooperative', 'savingType', 'member');
}

it('membuat tagihan bulanan untuk anggota aktif yang punya rekening', function (): void {
    ['cooperative' => $cooperative, 'savingType' => $savingType, 'member' => $member] = bulkObligationSetup();

    $result = app(SavingObligationBulkService::class)->generateMonthly(
        (int) $cooperative->id,
        2026,
        7,
    );

    expect($result->created)->toBe(1)
        ->and($result->skipped)->toBe(0)
        ->and($result->failed)->toBe(0)
        ->and(
            SavingObligation::query()
                ->where('member_id', $member->id)
                ->where('saving_type_id', $savingType->id)
                ->where('period_year', 2026)
                ->where('period_month', 7)
                ->where('obligated_amount', 25000)
                ->where('status', 'pending')
                ->where('is_release', false)
                ->exists()
        )->toBeTrue();
});

it('melewati tagihan yang sudah ada untuk periode yang sama', function (): void {
    ['cooperative' => $cooperative, 'savingType' => $savingType, 'member' => $member] = bulkObligationSetup();

    SavingObligation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'period_year' => 2026,
        'period_month' => 7,
        'obligated_amount' => 25000,
        'paid_amount' => 0,
        'remaining_amount' => 25000,
        'status' => 'pending',
        'is_release' => false,
    ]);

    $result = app(SavingObligationBulkService::class)->generateMonthly(
        (int) $cooperative->id,
        2026,
        7,
    );

    expect($result->created)->toBe(0)
        ->and($result->skipped)->toBe(1)
        ->and(SavingObligation::query()->where('period_year', 2026)->where('period_month', 7)->count())->toBe(1);
});

it('melewati anggota tanpa rekening jenis simpanan terkait', function (): void {
    ['cooperative' => $cooperative] = bulkObligationSetup(withAccount: false);

    $result = app(SavingObligationBulkService::class)->generateMonthly(
        (int) $cooperative->id,
        2026,
        7,
    );

    expect($result->created)->toBe(0)
        ->and($result->skipped)->toBe(0)
        ->and(SavingObligation::query()->count())->toBe(0);
});

it('menolak jika tidak ada jenis simpanan auto-generate', function (): void {
    ['cooperative' => $cooperative] = bulkObligationSetup(withAutoGenerateType: false);

    app(SavingObligationBulkService::class)->generateMonthly((int) $cooperative->id, 2026, 7);
})->throws(SavingOperationException::class);

it('menolak jika tidak ada anggota aktif', function (): void {
    ['cooperative' => $cooperative] = bulkObligationSetup(withMember: false);

    app(SavingObligationBulkService::class)->generateMonthly((int) $cooperative->id, 2026, 7);
})->throws(SavingOperationException::class);
