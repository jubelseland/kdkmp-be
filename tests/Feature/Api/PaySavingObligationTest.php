<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-pay-oblg-'.uniqid(),
        'name' => 'Koperasi Pay Obligation',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Pay Obligation',
        'member_number' => 'M-PAY-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'WAJIB-PAY',
        'minimum_amount' => 20000,
        'is_mandatory' => true,
        'is_active' => true,
    ]);

    $this->secondSavingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-PAY',
        'minimum_amount' => 50000,
        'is_mandatory' => true,
        'is_active' => true,
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->savingAccount = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $this->savingType->id,
        'account_number' => 'ACC-PAY-1',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $this->secondSavingAccount = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $this->secondSavingType->id,
        'account_number' => 'ACC-PAY-2',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $this->obligation = SavingObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $this->savingType->id,
        'period_year' => 2026,
        'period_month' => 7,
        'obligated_amount' => 20000,
        'paid_amount' => 0,
        'remaining_amount' => 20000,
        'status' => 'pending',
        'is_release' => true,
    ]);
});

it('membayar satu tagihan wajib dengan struktur response yang benar', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/obligations/pay', [
            'obligation_ids' => [$this->obligation->id],
            'payment_method_id' => $this->paymentMethod->id,
            'description' => 'Bayar wajib Juli',
        ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Pembayaran multiple tagihan wajib berhasil dilakukan. Menunggu konfirmasi admin.')
        ->assertJsonStructure([
            'data' => [
                'transactions' => [
                    [
                        'id',
                        'reference_number',
                        'amount',
                        'confirmation_status',
                        'description',
                        'transaction_date',
                        'created_at',
                    ],
                ],
                'obligations' => [
                    [
                        'id',
                        'period_display',
                        'paid_amount',
                        'remaining_amount',
                        'status',
                        'paid_off_date',
                    ],
                ],
                'saving_accounts' => [
                    [
                        'id',
                        'account_number',
                        'current_balance',
                        'note',
                    ],
                ],
                'summary' => [
                    'total_obligations_paid',
                    'total_amount',
                    'total_transactions',
                ],
            ],
        ])
        ->assertJsonPath('data.summary.total_obligations_paid', 1)
        ->assertJsonPath('data.summary.total_amount', 20000)
        ->assertJsonPath('data.summary.total_transactions', 1)
        ->assertJsonPath('data.obligations.0.period_display', 'Juli 2026')
        ->assertJsonPath('data.transactions.0.confirmation_status', 'pending')
        ->assertJsonMissingPath('data.payment');

    expect((float) $this->obligation->fresh()->paid_amount)->toBe(0.0)
        ->and((float) $this->savingAccount->fresh()->balance)->toBe(0.0)
        ->and(SavingTransaction::query()->count())->toBe(1);
});

it('membayar multiple tagihan beda jenis tabungan', function () {
    $secondObligation = SavingObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $this->secondSavingType->id,
        'period_year' => 2026,
        'period_month' => 7,
        'obligated_amount' => 50000,
        'paid_amount' => 0,
        'remaining_amount' => 50000,
        'status' => 'pending',
        'is_release' => true,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/obligations/pay', [
            'obligation_ids' => [$this->obligation->id, $secondObligation->id],
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.summary.total_obligations_paid', 2)
        ->assertJsonPath('data.summary.total_amount', 70000)
        ->assertJsonPath('data.summary.total_transactions', 2);

    expect(SavingTransaction::query()->count())->toBe(2);
});

it('menolak tagihan yang sudah lunas', function () {
    $this->obligation->update([
        'status' => 'paid',
        'paid_amount' => 20000,
        'remaining_amount' => 0,
        'paid_off_date' => now()->toDateString(),
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/obligations/pay', [
            'obligation_ids' => [$this->obligation->id],
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'saving.obligation_already_paid');

    expect(SavingTransaction::query()->count())->toBe(0);
});

it('menolak tagihan yang sudah tercukupi transaksi pending', function () {
    SavingTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'saving_account_id' => $this->savingAccount->id,
        'saving_obligation_id' => $this->obligation->id,
        'payment_method_id' => $this->paymentMethod->id,
        'transaction_type' => 'wajib',
        'amount' => 20000,
        'balance_before' => 0,
        'balance_after' => 0,
        'confirmation_status' => 'pending',
        'reference_number' => 'TRXPENDINGCOVER1',
        'description' => 'Pending existing',
        'transaction_date' => now()->toDateString(),
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/obligations/pay', [
            'obligation_ids' => [$this->obligation->id],
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'saving.obligation_already_covered');
    expect(SavingTransaction::query()->count())->toBe(1);
});

it('tidak menyimpan transaksi parsial jika rekening jenis tabungan tidak ada', function () {
    $orphanType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Hari Tua',
        'code' => 'HARI-PAY',
        'minimum_amount' => 10000,
        'is_active' => true,
    ]);

    $orphanObligation = SavingObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $orphanType->id,
        'period_year' => 2026,
        'period_month' => 8,
        'obligated_amount' => 10000,
        'paid_amount' => 0,
        'remaining_amount' => 10000,
        'status' => 'pending',
        'is_release' => true,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/obligations/pay', [
            'obligation_ids' => [$this->obligation->id, $orphanObligation->id],
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertNotFound()
        ->assertJsonPath('code', 'saving.account_not_found');
    expect(SavingTransaction::query()->count())->toBe(0);
});

it('mengembalikan validation_failed untuk tagihan yang tidak dapat diakses', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/obligations/pay', [
            'obligation_ids' => [999999],
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['obligation_ids.0']]);
});

it('mengembalikan validation_failed jika payload pembayaran kosong', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/obligations/pay', []);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['obligation_ids', 'payment_method_id']]);
});
