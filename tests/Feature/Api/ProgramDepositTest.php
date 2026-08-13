<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramPackage;
use App\Models\ProgramTransaction;
use App\Models\ProgramType;
use App\Models\User;
use App\Services\PaymentGateway\PaymentGatewayService;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-prog-deposit-'.uniqid(),
        'name' => 'Koperasi Program Deposit',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Program Deposit',
        'member_number' => 'M-PROG-DEP-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->programType = ProgramType::create([
        'code' => 'UMROH-DEP',
        'name' => 'Umroh',
        'description' => 'Program umroh',
        'is_active' => true,
    ]);

    $this->package = ProgramPackage::create([
        'cooperative_id' => $this->cooperative->id,
        'program_type_id' => $this->programType->id,
        'name' => 'Paket Deposit',
        'description' => 'Paket uji',
        'price' => 12000000,
        'is_active' => true,
    ]);

    $this->account = ProgramAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'program_package_id' => $this->package->id,
        'account_number' => 'PROG-DEP-1',
        'target_amount' => 12000000,
        'tenor_months' => 12,
        'monthly_deposit' => 1000000,
        'start_date' => '2026-01-01',
        'end_date' => '2027-01-01',
        'balance' => 0,
        'status' => 'saving',
    ]);

    $this->obligation = ProgramObligation::create([
        'cooperative_id' => $this->cooperative->id,
        'program_account_id' => $this->account->id,
        'installment_number' => 1,
        'period_year' => 2026,
        'period_month' => 7,
        'obligated_amount' => 1000000,
        'paid_amount' => 0,
        'remaining_amount' => 1000000,
        'due_date' => '2026-08-01',
        'status' => 'pending',
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Manual',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);
});

it('membuat deposit pending dengan struktur response', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/program-accounts/'.$this->account->id.'/transactions/deposit', [
            'program_obligation_id' => $this->obligation->id,
            'amount' => 500000,
            'payment_method_id' => $this->paymentMethod->id,
            'description' => 'Bayar sebagian',
        ]);

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Pembayaran tagihan sedang menunggu konfirmasi admin')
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
                    'transaction_date',
                    'created_at',
                ],
                'account' => [
                    'id',
                    'account_number',
                    'current_balance',
                    'expected_balance',
                    'note',
                ],
            ],
        ])
        ->assertJsonPath('data.transaction.confirmation_status', 'pending')
        ->assertJsonPath('data.transaction.amount', 500000)
        ->assertJsonPath('data.account.current_balance', 0)
        ->assertJsonPath('data.account.expected_balance', 500000)
        ->assertJsonMissingPath('data.payment');

    $this->assertDatabaseHas('program_transactions', [
        'program_account_id' => $this->account->id,
        'program_obligation_id' => $this->obligation->id,
        'amount' => 500000,
        'confirmation_status' => 'pending',
    ]);

    expect((float) $this->account->fresh()->balance)->toBe(0.0);
});

it('menolak jumlah melebihi sisa tagihan', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/program-accounts/'.$this->account->id.'/transactions/deposit', [
            'program_obligation_id' => $this->obligation->id,
            'amount' => 1500000,
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('code', 'program.amount_exceeds_remaining');

    expect(ProgramTransaction::query()->count())->toBe(0);
});

it('menolak tagihan yang sudah lunas', function () {
    $this->obligation->update([
        'status' => 'paid',
        'paid_amount' => 1000000,
        'remaining_amount' => 0,
        'paid_off_date' => '2026-07-15',
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/program-accounts/'.$this->account->id.'/transactions/deposit', [
            'program_obligation_id' => $this->obligation->id,
            'amount' => 100000,
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'program.obligation_already_paid');

    expect(ProgramTransaction::query()->count())->toBe(0);
});

it('menolak tagihan yang sudah tercakup transaksi pending', function () {
    ProgramTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'program_account_id' => $this->account->id,
        'program_obligation_id' => $this->obligation->id,
        'reference_number' => 'PROGTRXCOVER01',
        'transaction_type' => 'deposit',
        'amount' => 1000000,
        'balance_before' => 0,
        'balance_after' => 0,
        'payment_method_id' => $this->paymentMethod->id,
        'confirmation_status' => 'pending',
        'description' => 'Pending cover',
        'transaction_date' => '2026-07-18',
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/program-accounts/'.$this->account->id.'/transactions/deposit', [
            'program_obligation_id' => $this->obligation->id,
            'amount' => 100000,
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'program.obligation_already_covered');

    expect(ProgramTransaction::query()->count())->toBe(1);
});

it('mengembalikan validation_failed jika payload tidak valid', function () {
    $response = $this->actingAs($this->user)
        ->postJson('/api/program-accounts/'.$this->account->id.'/transactions/deposit', [
            'program_obligation_id' => $this->obligation->id,
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['amount']]);
});

it('mengembalikan 404 jika rekening bukan milik member', function () {
    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-PROG-DEP-002',
        'membership_status' => 'active',
        'phone' => '081111111111',
    ]);

    $otherAccount = ProgramAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $otherMember->id,
        'program_package_id' => $this->package->id,
        'account_number' => 'PROG-DEP-2',
        'target_amount' => 12000000,
        'tenor_months' => 12,
        'monthly_deposit' => 1000000,
        'start_date' => '2026-01-01',
        'end_date' => '2027-01-01',
        'balance' => 0,
        'status' => 'saving',
    ]);

    $response = $this->actingAs($this->user)
        ->postJson('/api/program-accounts/'.$otherAccount->id.'/transactions/deposit', [
            'program_obligation_id' => $this->obligation->id,
            'amount' => 100000,
            'payment_method_id' => $this->paymentMethod->id,
        ]);

    $response->assertNotFound()
        ->assertJsonPath('code', 'program.account_not_found');

    expect(ProgramTransaction::query()->count())->toBe(0);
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
        ->postJson('/api/program-accounts/'.$this->account->id.'/transactions/deposit', [
            'program_obligation_id' => $this->obligation->id,
            'amount' => 500000,
            'payment_method_id' => $automaticMethod->id,
        ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Gateway gagal')
        ->assertJsonPath('code', 'program.operation_failed');

    expect(ProgramTransaction::query()->count())->toBe(0);
});
