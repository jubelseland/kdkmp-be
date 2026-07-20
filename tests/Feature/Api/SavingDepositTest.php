<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use App\Services\PaymentGateway\PaymentGatewayService;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-deposit-'.uniqid(),
        'name' => 'Koperasi Deposit',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Deposit',
        'member_number' => 'M-DEPOSIT-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-DEPOSIT',
        'minimum_amount' => 10000,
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
        'account_number' => 'ACC-DEPOSIT-1',
        'balance' => 1000,
        'total_deposits' => 1000,
        'total_withdrawals' => 0,
    ]);
});

it('membuat setoran manual pending dengan struktur response deposit', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/deposit', [
            'saving_account_id' => $this->savingAccount->id,
            'amount' => 15000,
            'payment_method_id' => $this->paymentMethod->id,
            'description' => 'Setoran uji',
        ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Setoran berhasil dilakukan. Menunggu konfirmasi admin.')
        ->assertJsonStructure([
            'data' => [
                'transaction' => [
                    'id',
                    'reference_number',
                    'transaction_type',
                    'amount',
                    'balance_before',
                    'balance_after',
                    'confirmation_status',
                    'description',
                    'transaction_date',
                    'saving_account' => ['id', 'account_number'],
                    'payment_method' => ['id', 'name', 'type'],
                    'created_at',
                    'updated_at',
                ],
                'saving_account' => [
                    'id',
                    'account_number',
                    'current_balance',
                    'expected_balance',
                    'note',
                ],
            ],
        ])
        ->assertJsonPath('data.transaction.confirmation_status', 'pending')
        ->assertJsonPath('data.transaction.amount', 15000)
        ->assertJsonPath('data.saving_account.current_balance', 1000)
        ->assertJsonPath('data.saving_account.expected_balance', 16000)
        ->assertJsonMissingPath('data.payment');

    expect($response->json('data.transaction.created_at'))->toEndWith('Z');
    expect($response->json('data.transaction.updated_at'))->toEndWith('Z');

    $this->assertDatabaseHas('saving_transactions', [
        'saving_account_id' => $this->savingAccount->id,
        'amount' => 15000,
        'confirmation_status' => 'pending',
    ]);

    expect((float) $this->savingAccount->fresh()->balance)->toBe(1000.0);
});

it('menolak setoran di bawah minimum amount', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/deposit', [
            'saving_account_id' => $this->savingAccount->id,
            'amount' => 5000,
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'saving.minimum_amount_not_met');

    expect(SavingTransaction::query()->count())->toBe(0);
});

it('mengembalikan validation_failed jika payload tidak valid', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/deposit', [
            'saving_account_id' => $this->savingAccount->id,
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['amount']]);
});

it('mengembalikan 404 jika rekening bukan milik member', function () {
    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-DEPOSIT-002',
        'membership_status' => 'active',
        'phone' => '081111111111',
    ]);

    $otherAccount = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $otherMember->id,
        'saving_type_id' => $this->savingType->id,
        'account_number' => 'ACC-DEPOSIT-2',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/deposit', [
            'saving_account_id' => $otherAccount->id,
            'amount' => 15000,
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertNotFound()
        ->assertJsonPath('code', 'saving.account_not_found');
    expect(SavingTransaction::query()->count())->toBe(0);
});

it('menghapus transaksi jika inisiasi gateway gagal', function () {
    $automaticMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'VA Otomatis',
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->mock(PaymentGatewayService::class, function ($mock) {
        $mock->shouldReceive('initiate')
            ->once()
            ->andThrow(new RuntimeException('Gateway gagal'));
    });

    $response = $this->actingAs($this->user)
        ->postJson('/api/savings/deposit', [
            'saving_account_id' => $this->savingAccount->id,
            'amount' => 15000,
            'payment_method_id' => $automaticMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Gateway gagal')
        ->assertJsonPath('code', 'saving.operation_failed');

    expect(SavingTransaction::query()->count())->toBe(0);
});
