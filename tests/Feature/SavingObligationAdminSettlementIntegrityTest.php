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
use App\Services\SavingObligationPaymentService;
use App\Services\SavingTransactionSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-lunas-'.uniqid(),
        'name' => 'Koperasi Lunas',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota Lunas',
        'member_number' => 'M-LUNAS-1',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WJB-LUNAS',
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    $this->account = SavingAccount::updateOrCreate(
        ['member_id' => $member->id, 'saving_type_id' => $savingType->id],
        [
            'cooperative_id' => $cooperative->id,
            'account_number' => 'ACC-LUNAS-1',
            'balance' => 0,
            'total_deposits' => 0,
            'total_withdrawals' => 0,
        ],
    );

    $this->obligation = fn (int $month = 1): SavingObligation => SavingObligation::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'period_year' => 2026,
        'period_month' => $month,
        'obligated_amount' => 20000,
        'remaining_amount' => 20000,
        'status' => 'pending',
        'is_release' => true,
    ]);

    $this->payment = fn (SavingObligation $obligation, int $amount): SavingTransaction => SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $this->account->id,
        'saving_obligation_id' => $obligation->id,
        'payment_method_id' => $paymentMethod->id,
        'transaction_type' => 'wajib',
        'amount' => $amount,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => 'pending',
        'reference_number' => 'TRX'.uniqid(),
        'transaction_date' => now()->toDateString(),
    ]);

    $this->service = app(SavingObligationPaymentService::class);
});

it('menolak tandai lunas selama masih ada pembayaran anggota yang menunggu konfirmasi', function (): void {
    $obligation = ($this->obligation)();
    ($this->payment)($obligation, 20000);

    expect(fn () => $this->service->markPaidByAdmin([$obligation]))
        ->toThrow(SavingOperationException::class, 'menunggu konfirmasi')
        ->and($obligation->fresh()->status)->toBe('pending')
        ->and((float) $this->account->fresh()->balance)->toBe(0.0);
});

it('hanya membukukan sisa tagihan yang sudah dibayar sebagian', function (): void {
    $obligation = ($this->obligation)();
    app(SavingTransactionSettlementService::class)->settle(($this->payment)($obligation, 5000));

    $this->service->markPaidByAdmin([$obligation->fresh()]);

    expect((float) $this->account->fresh()->balance)->toBe(20000.0)
        ->and((float) $obligation->fresh()->paid_amount)->toBe(20000.0)
        ->and((float) $obligation->fresh()->remaining_amount)->toBe(0.0)
        ->and($obligation->fresh()->status)->toBe('paid');
});

it('membatalkan seluruh pilihan bila salah satu anggota tidak punya rekening simpanan', function (): void {
    $withAccount = ($this->obligation)();
    $otherType = SavingType::create([
        'cooperative_id' => $this->account->cooperative_id,
        'name' => 'Simpanan Pokok',
        'code' => 'PKK-LUNAS',
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);
    $withoutAccount = ($this->obligation)(2);
    $withoutAccount->update(['saving_type_id' => $otherType->id]);
    SavingAccount::query()->where('saving_type_id', $otherType->id)->forceDelete();

    expect(fn () => $this->service->markPaidByAdmin([$withAccount, $withoutAccount]))
        ->toThrow(SavingOperationException::class, 'rekening')
        ->and($withAccount->fresh()->status)->toBe('pending')
        ->and($withoutAccount->fresh()->status)->toBe('pending')
        ->and((float) $this->account->fresh()->balance)->toBe(0.0);
});
