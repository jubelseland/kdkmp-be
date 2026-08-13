<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Services\Simkopdes\SimkopdesSavingPayloadMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function savingMapperFixture(string $transactionType = 'wajib'): array
{
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '12345678901',
        'name' => 'Koperasi Simpanan',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => match ($transactionType) {
            'pokok' => 'Simpanan Pokok',
            'sukarela' => 'Simpanan Sukarela',
            default => 'Simpanan Wajib',
        },
        'code' => strtoupper($transactionType).'-MAP',
        'minimum_amount' => 20000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '1611050102890001',
        'full_name' => 'SURYADI',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '6281234567890',
        'membership_status' => 'active',
    ]);

    $account = SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'ACC-001',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    return compact('cooperative', 'savingType', 'member', 'account');
}

it('maps confirmed wajib payment to simkopdes saving payload', function (): void {
    ['cooperative' => $cooperative, 'account' => $account, 'savingType' => $savingType, 'member' => $member] = savingMapperFixture('wajib');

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
    ]);

    $transaction = SavingTransaction::make([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'saving_obligation_id' => $obligation->id,
        'transaction_type' => 'wajib',
        'amount' => 20000,
        'confirmation_status' => 'confirmed',
        'transaction_date' => '2026-01-15',
    ]);

    $payload = (new SimkopdesSavingPayloadMapper)->cooperativeSaving($transaction);

    expect($payload)->toBe([
        'nikop' => '12345678901',
        'tanggal_pengiriman' => '2026-01-15',
        'pembayaran_simpanan' => [
            [
                'nik' => '1611050102890001',
                'periode' => '2026-01',
                'nominal_pembayaran' => 20000,
                'type_simpanan' => 'Simpanan Wajib',
            ],
        ],
    ]);
});

it('sets periode empty string for simpanan pokok', function (): void {
    ['cooperative' => $cooperative, 'account' => $account] = savingMapperFixture('pokok');

    $transaction = SavingTransaction::make([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'transaction_type' => 'pokok',
        'amount' => 100000,
        'confirmation_status' => 'confirmed',
        'transaction_date' => '2026-01-15',
    ]);

    $row = (new SimkopdesSavingPayloadMapper)->paymentRow($transaction);

    expect($row['periode'])->toBe('')
        ->and($row['type_simpanan'])->toBe('Simpanan Pokok');
});

it('returns null for withdrawal transactions', function (): void {
    ['cooperative' => $cooperative, 'account' => $account] = savingMapperFixture('wajib');

    $transaction = SavingTransaction::make([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'transaction_type' => 'penarikan',
        'amount' => 5000,
        'confirmation_status' => 'confirmed',
        'transaction_date' => '2026-01-15',
    ]);

    expect((new SimkopdesSavingPayloadMapper)->cooperativeSaving($transaction))->toBeNull();
});

it('returns null for unconfirmed transactions', function (): void {
    ['cooperative' => $cooperative, 'account' => $account] = savingMapperFixture('wajib');

    $transaction = SavingTransaction::make([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'transaction_type' => 'wajib',
        'amount' => 20000,
        'confirmation_status' => 'pending',
        'transaction_date' => '2026-01-15',
    ]);

    expect((new SimkopdesSavingPayloadMapper)->cooperativeSaving($transaction))->toBeNull();
});
