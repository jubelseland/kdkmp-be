<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Services\PaymentGateway\BtnVaPaymentCallbackService;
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
