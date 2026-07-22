<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\IdempotencyRequest;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-idem-'.uniqid(),
        'name' => 'Koperasi Idempotency',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Idempotency',
        'member_number' => 'M-IDEM-001',
        'membership_status' => 'active',
        'phone' => '081234567890',
    ]);

    $this->savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKA-IDEM',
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
        'account_number' => 'ACC-IDEM-1',
        'balance' => 1000,
        'total_deposits' => 1000,
        'total_withdrawals' => 0,
    ]);

    $this->depositPayload = [
        'saving_account_id' => $this->savingAccount->id,
        'amount' => 15000,
        'payment_method_id' => $this->paymentMethod->id,
        'description' => 'Setoran idempotency',
    ];
});

function postDeposit($test, array $payload, ?string $key = null)
{
    $headers = $key !== null ? ['Idempotency-Key' => $key] : [];

    return $test->actingAs($test->user)
        ->postJson('/api/savings/deposit', $payload, $headers);
}

it('tetap memproses deposit tanpa Idempotency-Key (mode optional)', function () {
    $response = postDeposit($this, $this->depositPayload);

    $response->assertCreated()->assertJsonPath('success', true);

    expect(SavingTransaction::query()->count())->toBe(1);
    expect(IdempotencyRequest::query()->count())->toBe(0);
});

it('mereplay response untuk key + payload yang sama tanpa membuat transaksi ganda', function () {
    $first = postDeposit($this, $this->depositPayload, 'idem-key-001');
    $second = postDeposit($this, $this->depositPayload, 'idem-key-001');

    $first->assertCreated();
    $second->assertCreated();
    $second->assertHeader('Idempotency-Replayed', 'true');

    expect($second->json())->toEqual($first->json());
    expect($second->json('data.transaction.id'))->toBe($first->json('data.transaction.id'));
    expect($second->json('data.transaction.reference_number'))
        ->toBe($first->json('data.transaction.reference_number'));

    expect(SavingTransaction::query()->count())->toBe(1);
    expect(IdempotencyRequest::query()->count())->toBe(1);

    $record = IdempotencyRequest::query()->firstOrFail();
    expect($record->status)->toBe(IdempotencyRequest::STATUS_COMPLETED)
        ->and($record->operation)->toBe('savings.deposit')
        ->and($record->response_status)->toBe(201)
        ->and($record->actor_id)->toBe($this->user->id);
});

it('mengembalikan 409 idempotency_key_conflict untuk key sama dengan payload berbeda', function () {
    postDeposit($this, $this->depositPayload, 'idem-key-002')->assertCreated();

    $changed = array_merge($this->depositPayload, ['amount' => 20000]);
    $response = postDeposit($this, $changed, 'idem-key-002');

    assertApiFailure($response, 409, 'idempotency_key_conflict');

    expect(SavingTransaction::query()->count())->toBe(1);
});

it('mengembalikan 409 idempotency_in_progress jika permintaan masih diproses', function () {
    postDeposit($this, $this->depositPayload, 'idem-key-003')->assertCreated();

    IdempotencyRequest::query()->update([
        'status' => IdempotencyRequest::STATUS_PROCESSING,
        'expires_at' => now()->addDays(7),
    ]);

    $response = postDeposit($this, $this->depositPayload, 'idem-key-003');

    assertApiFailure($response, 409, 'idempotency_in_progress');
    expect(SavingTransaction::query()->count())->toBe(1);
});

it('mengizinkan reclaim untuk record processing yang sudah kedaluwarsa', function () {
    postDeposit($this, $this->depositPayload, 'idem-key-004')->assertCreated();

    IdempotencyRequest::query()->update([
        'status' => IdempotencyRequest::STATUS_PROCESSING,
        'expires_at' => now()->subMinute(),
    ]);

    $response = postDeposit($this, $this->depositPayload, 'idem-key-004');

    $response->assertCreated();

    $record = IdempotencyRequest::query()->firstOrFail();
    expect($record->status)->toBe(IdempotencyRequest::STATUS_COMPLETED);
    expect(IdempotencyRequest::query()->count())->toBe(1);
});

it('menolak Idempotency-Key yang melebihi panjang maksimum', function () {
    $response = postDeposit($this, $this->depositPayload, str_repeat('a', 101));

    assertApiValidationFailure($response, ['idempotency_key']);
    expect(SavingTransaction::query()->count())->toBe(0);
});

it('menyimpan error bisnis 4xx sebagai final dan mereplay-nya', function () {
    $belowMinimum = array_merge($this->depositPayload, ['amount' => 5000]);

    $first = postDeposit($this, $belowMinimum, 'idem-key-005');
    $second = postDeposit($this, $belowMinimum, 'idem-key-005');

    assertApiFailure($first, 422, 'saving.minimum_amount_not_met');
    assertApiFailure($second, 422, 'saving.minimum_amount_not_met');
    $second->assertHeader('Idempotency-Replayed', 'true');

    $record = IdempotencyRequest::query()->firstOrFail();
    expect($record->status)->toBe(IdempotencyRequest::STATUS_COMPLETED)
        ->and($record->response_status)->toBe(422);
});
