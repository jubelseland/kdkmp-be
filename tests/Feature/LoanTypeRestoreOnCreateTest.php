<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\LoanType;
use App\Services\LoanTypeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function cooperativeForLoanTypeRestore(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000777',
        'name' => 'Koperasi Loan Type Restore',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

it('memulihkan jenis pinjaman dari arsip saat membuat dengan kode yang sama', function (): void {
    $cooperative = cooperativeForLoanTypeRestore();

    $deleted = LoanType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Pinjaman Lama',
        'code' => 'PMU',
        'min_amount' => 100000,
        'max_amount' => 5000000,
        'interest_rate' => 2,
        'admin_fee' => 5000,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 0,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 0,
        'penalty_rate' => 1,
        'required_documents' => [],
        'is_active' => true,
    ]);
    $deleted->delete();

    $result = app(LoanTypeService::class)->createOrRestore([
        'name' => 'Pinjaman Modal Usaha',
        'code' => 'PMU',
        'min_amount' => 11111111,
        'max_amount' => 22222222,
        'interest_rate' => 1.6,
        'admin_fee' => 10000,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 10000,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 10000,
        'penalty_rate' => 5.5,
        'is_active' => true,
    ], $cooperative->id);

    expect($result->restored)->toBeTrue()
        ->and($result->loanType->id)->toBe($deleted->id)
        ->and($result->loanType->name)->toBe('Pinjaman Modal Usaha')
        ->and($result->loanType->trashed())->toBeFalse();

    expect(LoanType::query()->where('code', 'PMU')->count())->toBe(1);
});

it('menolak kode yang masih dipakai jenis pinjaman aktif', function (): void {
    $cooperative = cooperativeForLoanTypeRestore();

    LoanType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Pinjaman Aktif',
        'code' => 'AKTIF',
        'min_amount' => 100000,
        'max_amount' => 5000000,
        'interest_rate' => 2,
        'admin_fee' => 5000,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 0,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 0,
        'penalty_rate' => 1,
        'required_documents' => [],
        'is_active' => true,
    ]);

    app(LoanTypeService::class)->createOrRestore([
        'name' => 'Duplikat',
        'code' => 'AKTIF',
        'min_amount' => 100000,
        'max_amount' => 5000000,
        'interest_rate' => 2,
        'admin_fee' => 5000,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 0,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 0,
        'penalty_rate' => 1,
        'is_active' => true,
    ], $cooperative->id);
})->throws(ValidationException::class);
