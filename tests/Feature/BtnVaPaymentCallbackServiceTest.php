<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use App\Services\PaymentGateway\BtnVaPaymentCallbackService;
use App\Services\PaymentGateway\PaymentReviewService;
use App\Services\SavingTransactionSettlementService;
use App\Support\MemberNumberGenerator;
use App\Support\VirtualAccountNumberGenerator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Mail::fake();
    Notification::fake();
});

function callbackServiceCooperative(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000'.substr(uniqid(), -3),
        'name' => 'Koperasi Callback',
        'slug' => 'koperasi-callback-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

function callbackServiceMember(Cooperative $cooperative): Member
{
    return Member::create([
        'cooperative_id' => $cooperative->id,
        'member_number' => MemberNumberGenerator::generate($cooperative->id),
        'nik' => '3201'.str_pad((string) random_int(1, 999999999999), 12, '0', STR_PAD_LEFT),
        'full_name' => 'Anggota Callback',
        'gender' => 'male',
        'phone' => '0812'.random_int(10000000, 99999999),
        'membership_status' => 'active',
        'join_date' => now()->toDateString(),
    ]);
}

function callbackServicePendingSession(float $amount = 50000): array
{
    $cooperative = callbackServiceCooperative();
    $member = callbackServiceMember($cooperative);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'VA BTN',
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'account_details' => [
            'provider' => 'btn',
            'channel' => 'virtual_account',
            'settlement_account_number' => '1234567890',
            'settlement_account_holder' => $cooperative->name,
        ],
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUK-'.uniqid(),
        'minimum_amount' => 0,
        'is_active' => true,
    ]);

    $account = SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $savingType->id,
        'account_number' => 'SAV-'.uniqid(),
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $transaction = SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'reference_number' => 'REF-'.uniqid(),
        'transaction_type' => 'sukarela',
        'amount' => $amount,
        'balance_before' => 0,
        'balance_after' => 0,
        'payment_method_id' => $paymentMethod->id,
        'confirmation_status' => 'pending',
        'description' => 'Setoran uji callback service',
        'transaction_date' => now()->toDateString(),
    ]);

    $vaInfo = VirtualAccountNumberGenerator::primaryForMember($member);

    $session = PaymentGatewaySession::create([
        'cooperative_id' => $cooperative->id,
        'payment_method_id' => $paymentMethod->id,
        'member_id' => $member->id,
        'provider' => 'btn',
        'channel' => 'virtual_account',
        'va_strategy' => 'primary',
        'customer_no' => $vaInfo['customer_no'],
        'partner_service_id' => $vaInfo['partner_service_id'],
        'payable_type' => $transaction->getMorphClass(),
        'payable_id' => $transaction->id,
        'external_order_id' => $vaInfo['virtual_account_no'],
        'external_trx_id' => 'TRX-CB-SVC',
        'amount' => $amount,
        'currency' => 'IDR',
        'status' => PaymentGatewaySession::STATUS_PENDING,
    ]);

    return compact('session', 'transaction', 'vaInfo');
}

it('menolak payload tanpa field wajib', function (): void {
    $result = app(BtnVaPaymentCallbackService::class)->handle([
        'partnerServiceId' => '96436',
        'customerNo' => '123',
    ]);

    expect($result->httpStatus)->toBe(400)
        ->and($result->responseCode())->toBe('4002501')
        ->and($result->body['responseMessage'])->toContain('Missing required field');
});

it('mengembalikan bill not found bila session tidak ada', function (): void {
    $result = app(BtnVaPaymentCallbackService::class)->handle([
        'partnerServiceId' => '96436',
        'customerNo' => '000000000000000',
        'virtualAccountNo' => '96436000000000001',
        'trxId' => 'TRX-MISSING',
        'paymentRequestId' => 'PREQ-MISSING',
        'paidAmount' => [
            'value' => '10000.00',
            'currency' => 'IDR',
        ],
    ]);

    expect($result->httpStatus)->toBe(404)
        ->and($result->responseCode())->toBe('4042512');
});

it('menolak callback bila amount tidak cocok dengan session', function (): void {
    ['session' => $session, 'vaInfo' => $vaInfo] = callbackServicePendingSession(50000);

    $result = app(BtnVaPaymentCallbackService::class)->handle([
        'partnerServiceId' => $session->partner_service_id,
        'customerNo' => $session->customer_no,
        'virtualAccountNo' => $vaInfo['virtual_account_no'],
        'virtualAccountName' => 'ANGGOTA',
        'trxId' => $session->external_trx_id,
        'paymentRequestId' => 'PREQ-MISMATCH',
        'paidAmount' => [
            'value' => '1000.00',
            'currency' => 'IDR',
        ],
    ]);

    expect($result->httpStatus)->toBe(400)
        ->and($result->responseCode())->toBe('4002500')
        ->and($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PENDING);
});

it('men-settle session pending dan menandai sukses', function (): void {
    ['session' => $session, 'transaction' => $transaction, 'vaInfo' => $vaInfo] = callbackServicePendingSession(50000);

    $result = app(BtnVaPaymentCallbackService::class)->handle([
        'partnerServiceId' => $session->partner_service_id,
        'customerNo' => $session->customer_no,
        'virtualAccountNo' => $vaInfo['virtual_account_no'],
        'virtualAccountName' => 'ANGGOTA',
        'trxId' => $session->external_trx_id,
        'paymentRequestId' => 'PREQ-OK',
        'paidAmount' => [
            'value' => '50000.00',
            'currency' => 'IDR',
        ],
        'trxDateTime' => now()->toIso8601String(),
    ]);

    expect($result->isSuccessful())->toBeTrue()
        ->and($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PAID)
        ->and($transaction->fresh()->confirmation_status)->toBe('confirmed');
});

it('menolak paymentRequestId yang sama dengan payload berbeda', function (): void {
    ['session' => $session, 'vaInfo' => $vaInfo] = callbackServicePendingSession(50000);
    $payload = [
        'partnerServiceId' => $session->partner_service_id,
        'customerNo' => $session->customer_no,
        'virtualAccountNo' => $vaInfo['virtual_account_no'],
        'trxId' => $session->external_trx_id,
        'paymentRequestId' => 'PREQ-CONFLICT',
        'paidAmount' => ['value' => '50000.00', 'currency' => 'IDR'],
    ];

    $first = app(BtnVaPaymentCallbackService::class)->handle($payload);
    $second = app(BtnVaPaymentCallbackService::class)->handle([
        ...$payload,
        'paidAmount' => ['value' => '50000.01', 'currency' => 'IDR'],
    ]);

    expect($first->isSuccessful())->toBeTrue()
        ->and($second->httpStatus)->toBe(409)
        ->and($second->responseCode())->toBe('4092500');
});

it('menolak callback bila identitas VA tidak konsisten dengan trxId', function (): void {
    ['session' => $session] = callbackServicePendingSession(50000);

    $result = app(BtnVaPaymentCallbackService::class)->handle([
        'partnerServiceId' => $session->partner_service_id,
        'customerNo' => $session->customer_no,
        'virtualAccountNo' => '96436000000000999',
        'trxId' => $session->external_trx_id,
        'paymentRequestId' => 'PREQ-WRONG-VA',
        'paidAmount' => ['value' => '50000.00', 'currency' => 'IDR'],
    ]);

    expect($result->httpStatus)->toBe(400)
        ->and($result->responseCode())->toBe('4002500')
        ->and($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PENDING);
});

function lateCallbackPayload(PaymentGatewaySession $session, string $paymentRequestId, string $amount = '50000.00', ?string $trxId = null): array
{
    return [
        'partnerServiceId' => $session->partner_service_id,
        'customerNo' => $session->customer_no,
        'virtualAccountNo' => $session->external_order_id,
        'virtualAccountName' => 'ANGGOTA',
        'trxId' => $trxId ?? $session->external_trx_id,
        'paymentRequestId' => $paymentRequestId,
        'paidAmount' => ['value' => $amount, 'currency' => 'IDR'],
        'trxDateTime' => now()->toIso8601String(),
    ];
}

it('mengakui callback terlambat dan memasukkan ke antrean tinjau saat transaksi sudah dibatalkan', function (): void {
    ['session' => $session, 'transaction' => $transaction] = callbackServicePendingSession(50000);
    $session->update(['status' => PaymentGatewaySession::STATUS_EXPIRED]);
    $transaction->update(['confirmation_status' => 'cancelled']);

    $result = app(BtnVaPaymentCallbackService::class)->handle(lateCallbackPayload($session, 'PREQ-LATE-1'));
    $event = PaymentGatewayCallbackEvent::query()->where('payment_request_id', 'PREQ-LATE-1')->first();

    expect($result->isSuccessful())->toBeTrue()
        ->and($event->needsReview())->toBeTrue()
        ->and($event->cooperative_id)->toBe($session->cooperative_id)
        ->and($event->review_reason)->toContain('kedaluwarsa')
        ->and($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_EXPIRED)
        ->and($session->fresh()->provider_status)->toBe('paid_after_expiry')
        ->and($transaction->fresh()->confirmation_status)->toBe('cancelled');
});

it('men-settle callback terlambat saat transaksi masih pending', function (): void {
    ['session' => $session, 'transaction' => $transaction] = callbackServicePendingSession(50000);
    $session->update(['status' => PaymentGatewaySession::STATUS_FAILED]);

    $result = app(BtnVaPaymentCallbackService::class)->handle(lateCallbackPayload($session, 'PREQ-LATE-2'));

    expect($result->isSuccessful())->toBeTrue()
        ->and($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PAID)
        ->and($session->fresh()->provider_status)->toBe('paid_after_expiry')
        ->and($transaction->fresh()->confirmation_status)->toBe('confirmed')
        ->and(PaymentGatewayCallbackEvent::query()->needsReview()->count())->toBe(0);
});

it('mengabaikan pengiriman ulang callback terlambat dengan paymentRequestId yang sama', function (): void {
    ['session' => $session, 'transaction' => $transaction] = callbackServicePendingSession(50000);
    $session->update(['status' => PaymentGatewaySession::STATUS_EXPIRED]);
    $transaction->update(['confirmation_status' => 'cancelled']);
    $service = app(BtnVaPaymentCallbackService::class);

    $service->handle(lateCallbackPayload($session, 'PREQ-LATE-3'));
    $replay = $service->handle(lateCallbackPayload($session, 'PREQ-LATE-3'));

    expect($replay->isSuccessful())->toBeTrue()
        ->and(PaymentGatewayCallbackEvent::query()->where('payment_request_id', 'PREQ-LATE-3')->count())->toBe(1);
});

it('menolak callback terlambat bila nominal tidak cocok', function (): void {
    ['session' => $session] = callbackServicePendingSession(50000);
    $session->update(['status' => PaymentGatewaySession::STATUS_EXPIRED]);

    $result = app(BtnVaPaymentCallbackService::class)->handle(lateCallbackPayload($session, 'PREQ-LATE-4', '1000.00'));

    expect($result->httpStatus)->toBe(400)
        ->and(PaymentGatewayCallbackEvent::query()->where('payment_request_id', 'PREQ-LATE-4')->exists())->toBeFalse();
});

it('tidak salah mengakui callback terlambat ke tagihan lama yang sudah lunas di VA utama yang sama', function (): void {
    ['session' => $expiredSession, 'transaction' => $transaction] = callbackServicePendingSession(50000);
    $paidSession = $expiredSession->replicate()->fill([
        'external_trx_id' => 'TRX-OLD-PAID',
        'status' => PaymentGatewaySession::STATUS_PAID,
        'payment_request_id' => 'PREQ-OLD',
    ]);
    $paidSession->save();
    $expiredSession->update(['status' => PaymentGatewaySession::STATUS_EXPIRED]);
    $transaction->update(['confirmation_status' => 'cancelled']);

    app(BtnVaPaymentCallbackService::class)->handle(lateCallbackPayload($expiredSession, 'PREQ-LATE-5'));
    $event = PaymentGatewayCallbackEvent::query()->where('payment_request_id', 'PREQ-LATE-5')->first();

    expect($event->payment_gateway_session_id)->toBe($expiredSession->id)
        ->and($event->needsReview())->toBeTrue();
});

it('memasukkan ke antrean tinjau pembayaran ke VA lunas dengan trxId yang tidak dikenal', function (): void {
    ['session' => $session] = callbackServicePendingSession(50000);
    $session->update(['status' => PaymentGatewaySession::STATUS_PAID]);

    $result = app(BtnVaPaymentCallbackService::class)->handle(lateCallbackPayload($session, 'PREQ-UNKNOWN', trxId: 'TRX-TIDAK-DIKENAL'));
    $event = PaymentGatewayCallbackEvent::query()->where('payment_request_id', 'PREQ-UNKNOWN')->first();

    expect($result->isSuccessful())->toBeTrue()
        ->and($event->needsReview())->toBeTrue()
        ->and($event->review_reason)->toContain('trxId tidak dikenal');
});

it('memasukkan ke antrean tinjau pembayaran VA untuk transaksi yang sudah ditolak admin', function (): void {
    ['session' => $session, 'transaction' => $transaction] = callbackServicePendingSession();
    app(SavingTransactionSettlementService::class)->rejectPending($transaction, 'Salah input');

    $result = app(BtnVaPaymentCallbackService::class)->handle(lateCallbackPayload($session, 'PREQ-REJECTED'));

    $event = PaymentGatewayCallbackEvent::query()->where('payment_request_id', 'PREQ-REJECTED')->firstOrFail();

    expect($result->httpStatus)->toBe(200)
        ->and($event->needsReview())->toBeTrue()
        ->and($event->cooperative_id)->toBe($session->cooperative_id)
        ->and($event->review_reason)->toContain('ditolak')
        ->and($transaction->refresh()->confirmation_status)->toBe('rejected')
        ->and((float) $transaction->savingAccount->balance)->toBe(0.0);

    app(PaymentReviewService::class)->settle($event, User::factory()->create());

    expect($transaction->refresh()->confirmation_status)->toBe('confirmed')
        ->and((float) $transaction->savingAccount->refresh()->balance)->toBe(50000.0);
});

it('mengisi koperasi pada pembayaran lama yang tercatat tanpa koperasi', function (): void {
    ['session' => $session] = callbackServicePendingSession();
    $events = collect(['PREQ-LAMA-1' => $session->id, 'PREQ-LAMA-2' => null])
        ->map(fn (?int $sessionId, string $paymentRequestId): PaymentGatewayCallbackEvent => PaymentGatewayCallbackEvent::create([
            'provider' => 'btn',
            'payment_request_id' => $paymentRequestId,
            'payment_gateway_session_id' => $sessionId,
            'review_status' => PaymentGatewayCallbackEvent::REVIEW_PENDING,
        ]));

    (require database_path('migrations/2027_01_02_090000_backfill_cooperative_on_payment_gateway_callback_events.php'))->up();

    expect($events['PREQ-LAMA-1']->fresh()->cooperative_id)->toBe($session->cooperative_id)
        ->and($events['PREQ-LAMA-2']->fresh()->cooperative_id)->toBeNull();
});
