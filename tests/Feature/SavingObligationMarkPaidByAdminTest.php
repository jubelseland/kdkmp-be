<?php

use App\Enums\CooperativeType;
use App\Exceptions\SavingOperationException;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use App\Services\SavingObligationPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('menandai kewajiban lunas oleh admin dan mengupdate saldo', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-ob-admin-'.$suffix,
        'name' => 'Koperasi OB Admin',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $admin = User::factory()->create(['cooperative_id' => $cooperative->id]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-'.$suffix,
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota OB',
        'member_number' => 'M-OB-'.$suffix,
        'membership_status' => 'active',
        'phone' => '08123',
    ]);

    $account = SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'ACC-OB-'.$suffix,
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $obligation = SavingObligation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'period_year' => 2026,
        'period_month' => 1,
        'obligated_amount' => 20000,
        'paid_amount' => 0,
        'remaining_amount' => 20000,
        'status' => 'pending',
        'is_release' => true,
    ]);

    $this->actingAs($admin);

    $result = app(SavingObligationPaymentService::class)->markPaidByAdmin([$obligation], $admin->id);

    expect($result['paid_count'])->toBe(1)
        ->and($obligation->refresh()->status)->toBe('paid')
        ->and((float) $obligation->paid_amount)->toBe(20000.0)
        ->and((float) $account->refresh()->balance)->toBe(20000.0)
        ->and(SavingTransaction::query()->where('saving_obligation_id', $obligation->id)->count())->toBe(1);
});

it('menolak tandai lunas jika metode pembayaran aktif belum ada', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-ob-fail-'.$suffix,
        'name' => 'Koperasi OB Fail',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-F-'.$suffix,
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota OB Fail',
        'member_number' => 'M-OBF-'.$suffix,
        'membership_status' => 'active',
        'phone' => '08123',
    ]);

    $obligation = SavingObligation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'period_year' => 2026,
        'period_month' => 2,
        'obligated_amount' => 20000,
        'paid_amount' => 0,
        'remaining_amount' => 20000,
        'status' => 'pending',
        'is_release' => true,
    ]);

    expect(fn () => app(SavingObligationPaymentService::class)->markPaidByAdmin([$obligation]))
        ->toThrow(SavingOperationException::class);
});
