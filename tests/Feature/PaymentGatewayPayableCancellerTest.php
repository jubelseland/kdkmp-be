<?php

use App\Models\LoanPayment;
use App\Models\Order;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewaySession;
use App\Models\ProgramTransaction;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Repositories\ProgramRepository;
use App\Repositories\SavingRepository;
use App\Services\OrderCheckoutService;
use App\Services\PaymentGateway\PaymentGatewayPayableCanceller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    Schema::disableForeignKeyConstraints();
});

afterEach(function (): void {
    Schema::enableForeignKeyConstraints();
});

function cancellerSession(Model $payable, string $status, array $attributes = []): PaymentGatewaySession
{
    return PaymentGatewaySession::factory()->create([
        'cooperative_id' => 1,
        'payment_method_id' => 1,
        'member_id' => 1,
        'payable_type' => $payable->getMorphClass(),
        'payable_id' => $payable->getKey(),
        'external_trx_id' => 'TRX'.strtoupper(bin2hex(random_bytes(8))),
        'status' => $status,
        ...$attributes,
    ]);
}

function cancellerSavingTransaction(string $status = 'pending'): SavingTransaction
{
    return SavingTransaction::withoutEvents(fn () => SavingTransaction::query()->create([
        'cooperative_id' => 1,
        'saving_account_id' => 1,
        'reference_number' => 'SAV-'.uniqid(),
        'transaction_type' => 'sukarela',
        'amount' => 25000,
        'balance_before' => 0,
        'balance_after' => 0,
        'payment_method_id' => 1,
        'confirmation_status' => $status,
        'transaction_date' => now()->toDateString(),
    ]));
}

function cancellerProgramTransaction(int $obligationId, string $status = 'pending'): ProgramTransaction
{
    return ProgramTransaction::withoutEvents(fn () => ProgramTransaction::query()->create([
        'cooperative_id' => 1,
        'program_account_id' => 1,
        'program_obligation_id' => $obligationId,
        'reference_number' => 'PRG-'.uniqid(),
        'transaction_type' => 'deposit',
        'amount' => 500000,
        'balance_before' => 0,
        'balance_after' => 0,
        'payment_method_id' => 1,
        'confirmation_status' => $status,
        'transaction_date' => now()->toDateString(),
    ]));
}

it('membatalkan transaksi simpanan beserta sibling saat VA expired', function (): void {
    $primary = cancellerSavingTransaction();
    $sibling = cancellerSavingTransaction();
    $confirmedSibling = cancellerSavingTransaction('confirmed');
    $session = cancellerSession($primary, PaymentGatewaySession::STATUS_EXPIRED, [
        'request_payload' => ['sibling_payable_ids' => [$sibling->id, $confirmedSibling->id]],
    ]);

    $cancelled = app(PaymentGatewayPayableCanceller::class)->cancelForEndedSession($session, 'VA kedaluwarsa');

    expect($cancelled)->toBeTrue()
        ->and($primary->fresh()->confirmation_status)->toBe('cancelled')
        ->and($primary->fresh()->rejection_reason)->toBe('VA kedaluwarsa')
        ->and($sibling->fresh()->confirmation_status)->toBe('cancelled')
        ->and($confirmedSibling->fresh()->confirmation_status)->toBe('confirmed');
});

it('membatalkan transaksi program sehingga tagihan bisa dibayar ulang', function (): void {
    $transaction = cancellerProgramTransaction(obligationId: 77);
    $session = cancellerSession($transaction, PaymentGatewaySession::STATUS_EXPIRED);

    expect(app(ProgramRepository::class)->sumCoveredObligationAmount(77))->toBe(500000.0);

    app(PaymentGatewayPayableCanceller::class)->cancelForEndedSession($session, 'VA kedaluwarsa');

    expect($transaction->fresh()->confirmation_status)->toBe('cancelled')
        ->and(app(ProgramRepository::class)->sumCoveredObligationAmount(77))->toBe(0.0);
});

it('membatalkan pembayaran pinjaman pending dengan catatan alasan', function (): void {
    $payment = LoanPayment::withoutEvents(fn () => LoanPayment::query()->create([
        'cooperative_id' => 1,
        'reference_number' => 'PAY-'.uniqid(),
        'loan_id' => 1,
        'loan_schedule_id' => 1,
        'payment_method_id' => 1,
        'amount' => 124000,
        'principal_payment' => 0,
        'interest_payment' => 0,
        'late_fee_payment' => 0,
        'payment_date' => now()->toDateString(),
        'status' => 'pending',
    ]));
    $session = cancellerSession($payment, PaymentGatewaySession::STATUS_FAILED);

    app(PaymentGatewayPayableCanceller::class)->cancelForEndedSession($session, 'Pembuatan VA gagal');

    expect($payment->fresh()->status)->toBe('cancelled')
        ->and($payment->fresh()->notes)->toBe('Pembuatan VA gagal');
});

it('membatalkan order pending lewat kompensasi checkout yang mengembalikan stok', function (): void {
    $order = new Order;
    $order->id = 987654;
    $order->status = 'pending';
    $session = cancellerSession($order, PaymentGatewaySession::STATUS_EXPIRED);
    $session->setRelation('payable', $order);

    $this->mock(OrderCheckoutService::class, function ($mock) use ($order): void {
        $mock->shouldReceive('compensateFailedCheckout')
            ->once()
            ->withArgs(fn (Order $passed, string $reason): bool => $passed->is($order) && $reason === 'VA kedaluwarsa');
    });

    app(PaymentGatewayPayableCanceller::class)->cancelForEndedSession($session, 'VA kedaluwarsa');
});

it('tidak membatalkan transaksi yang sudah dikonfirmasi admin', function (): void {
    $transaction = cancellerProgramTransaction(obligationId: 78, status: 'confirmed');
    $session = cancellerSession($transaction, PaymentGatewaySession::STATUS_EXPIRED);

    expect(app(PaymentGatewayPayableCanceller::class)->cancelForEndedSession($session, 'VA kedaluwarsa'))->toBeFalse()
        ->and($transaction->fresh()->confirmation_status)->toBe('confirmed');
});

it('tidak membatalkan transaksi yang masih punya upaya pembayaran lain yang aktif', function (string $otherStatus): void {
    $transaction = cancellerSavingTransaction();
    $ended = cancellerSession($transaction, PaymentGatewaySession::STATUS_EXPIRED);
    cancellerSession($transaction, $otherStatus);

    expect(app(PaymentGatewayPayableCanceller::class)->cancelForEndedSession($ended, 'VA kedaluwarsa'))->toBeFalse()
        ->and($transaction->fresh()->confirmation_status)->toBe('pending');
})->with([
    'pending' => [PaymentGatewaySession::STATUS_PENDING],
    'paid' => [PaymentGatewaySession::STATUS_PAID],
]);

it('tidak membatalkan apa pun untuk session yang belum berakhir', function (): void {
    $transaction = cancellerSavingTransaction();
    $session = cancellerSession($transaction, PaymentGatewaySession::STATUS_PENDING);

    expect(app(PaymentGatewayPayableCanceller::class)->cancelForEndedSession($session, 'VA kedaluwarsa'))->toBeFalse()
        ->and($transaction->fresh()->confirmation_status)->toBe('pending');
});

it('command expire membatalkan transaksi dari session gagal yang sudah lewat 5 menit', function (): void {
    $old = cancellerSavingTransaction();
    $recent = cancellerSavingTransaction();
    $oldSession = cancellerSession($old, PaymentGatewaySession::STATUS_FAILED);
    $oldSession->forceFill(['updated_at' => now()->subMinutes(10)])->saveQuietly();
    cancellerSession($recent, PaymentGatewaySession::STATUS_FAILED);

    $this->artisan('payments:expire-gateway-sessions')
        ->expectsOutputToContain('Transaksi dibatalkan dari session gagal: 1')
        ->assertSuccessful();

    expect($old->fresh()->confirmation_status)->toBe('cancelled')
        ->and($recent->fresh()->confirmation_status)->toBe('pending');
});

it('menandai transaksi yang dibatalkan otomatis oleh gateway', function (): void {
    $transaction = cancellerSavingTransaction();
    $session = cancellerSession($transaction, PaymentGatewaySession::STATUS_EXPIRED);

    app(PaymentGatewayPayableCanceller::class)->cancelForEndedSession($session, 'VA kedaluwarsa');

    expect($transaction->fresh()->isGatewayCancelled())->toBeTrue();
});

it('menyembunyikan transaksi batal otomatis dari riwayat anggota kecuali diminta lewat filter', function (): void {
    $account = SavingAccount::withoutEvents(fn () => SavingAccount::query()->create([
        'cooperative_id' => 1,
        'member_id' => 55,
        'saving_type_id' => 1,
        'account_number' => 'SAV-RIWAYAT-'.uniqid(),
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]));
    $visible = cancellerSavingTransaction('confirmed');
    $adminCancelled = cancellerSavingTransaction('cancelled');
    $gatewayCancelled = cancellerSavingTransaction('cancelled');
    SavingTransaction::query()->whereKey([$visible->id, $adminCancelled->id, $gatewayCancelled->id])->update(['saving_account_id' => $account->id]);
    $gatewayCancelled->forceFill(['gateway_cancelled_at' => now()])->saveQuietly();
    $repository = app(SavingRepository::class);

    $default = $repository->getPaginatedTransactions(55, 1)->pluck('id');
    $filtered = $repository->getPaginatedTransactions(55, 1, ['confirmation_status' => 'cancelled'])->pluck('id');

    expect($default)->toContain($visible->id, $adminCancelled->id)
        ->and($default)->not->toContain($gatewayCancelled->id)
        ->and($filtered)->toContain($adminCancelled->id, $gatewayCancelled->id);
});

it('soft delete transaksi batal otomatis setelah 90 hari tanpa menyentuh yang lain', function (): void {
    $old = cancellerSavingTransaction('cancelled');
    $recent = cancellerSavingTransaction('cancelled');
    $adminCancelled = cancellerSavingTransaction('cancelled');
    $awaitingReview = cancellerSavingTransaction('cancelled');
    $old->forceFill(['gateway_cancelled_at' => now()->subDays(91)])->saveQuietly();
    $recent->forceFill(['gateway_cancelled_at' => now()->subDays(10)])->saveQuietly();
    $awaitingReview->forceFill(['gateway_cancelled_at' => now()->subDays(120)])->saveQuietly();
    $adminCancelled->forceFill(['updated_at' => now()->subDays(200)])->saveQuietly();
    $session = cancellerSession($awaitingReview, PaymentGatewaySession::STATUS_EXPIRED);
    PaymentGatewayCallbackEvent::query()->create([
        'provider' => 'btn',
        'payment_request_id' => 'PREQ-PRUNE-'.uniqid(),
        'payment_gateway_session_id' => $session->id,
        'review_status' => PaymentGatewayCallbackEvent::REVIEW_PENDING,
        'review_reason' => 'uji',
    ]);

    $this->artisan('payments:prune-cancelled-transactions', ['--dry-run' => true])->assertSuccessful();
    expect(SavingTransaction::query()->whereKey($old->id)->exists())->toBeTrue();

    $this->artisan('payments:prune-cancelled-transactions')->assertSuccessful();

    expect(SavingTransaction::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(SavingTransaction::withTrashed()->whereKey($old->id)->exists())->toBeTrue()
        ->and(SavingTransaction::query()->whereKey($recent->id)->exists())->toBeTrue()
        ->and(SavingTransaction::query()->whereKey($adminCancelled->id)->exists())->toBeTrue()
        ->and(SavingTransaction::query()->whereKey($awaitingReview->id)->exists())->toBeTrue();
});
