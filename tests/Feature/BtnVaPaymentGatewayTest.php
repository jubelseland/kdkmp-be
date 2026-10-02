<?php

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
use App\Services\PaymentGateway\PaymentGatewayProcessor;
use App\Services\PaymentGateway\PaymentGatewayService;
use App\Services\PaymentGateway\Providers\Btn\BtnVaProvider;
use App\Support\VirtualAccountNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    Notification::fake();

    config([
        'services.btn.institution_code' => '6436',
        'services.btn.api_key' => 'test-api-key',
        'services.btn.api_secret' => 'test-api-secret',
        'services.btn.oauth_id' => 'test-oauth-id',
        'services.btn.base_url' => 'https://devapi.btn.co.id/snap/v1',
        'services.btn.is_production' => false,
        'services.btn.private_key_path' => storage_path('keys/btn_private_key.pem'),
        'services.btn.va_expiry_minutes' => 30,
    ]);

    if (! is_dir(storage_path('keys'))) {
        mkdir(storage_path('keys'), 0777, true);
    }

    if (! file_exists(storage_path('keys/btn_private_key.pem'))) {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($key, $privateKey);
        file_put_contents(storage_path('keys/btn_private_key.pem'), $privateKey);
    }
});

function btnGatewayCooperative(string $suffix = 'a'): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000'.substr(uniqid(), -3),
        'name' => 'Koperasi VA '.$suffix,
        'slug' => 'koperasi-va-'.$suffix.'-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

function btnGatewayMember(Cooperative $cooperative, string $name = 'Anggota VA'): Member
{
    return Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201'.str_pad((string) random_int(1, 999999999999), 12, '0', STR_PAD_LEFT),
        'full_name' => $name,
        'gender' => 'male',
        'phone' => '0812'.random_int(10000000, 99999999),
        'membership_status' => 'active',
        'join_date' => now()->toDateString(),
    ]);
}

function btnVaPaymentMethod(Cooperative $cooperative, string $settlementAccount): PaymentMethod
{
    return PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'VA BTN',
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'account_details' => [
            'provider' => 'btn',
            'channel' => 'virtual_account',
            'settlement_account_number' => $settlementAccount,
            'settlement_account_holder' => $cooperative->name,
        ],
        'is_active' => true,
        'requires_proof' => false,
    ]);
}

function btnSavingTransaction(Member $member, Cooperative $cooperative, float $amount = 50000, ?PaymentMethod $paymentMethod = null): SavingTransaction
{
    $paymentMethod ??= PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Cash',
        'type' => 'cash',
        'payment_mode' => PaymentMode::Manual,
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

    return SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'reference_number' => 'REF-'.uniqid(),
        'transaction_type' => 'sukarela',
        'amount' => $amount,
        'balance_before' => 0,
        'balance_after' => 0,
        'payment_method_id' => $paymentMethod->id,
        'confirmation_status' => 'pending',
        'description' => 'Setoran uji VA',
        'transaction_date' => now()->toDateString(),
    ]);
}

function fakeBtnHttpSuccess(?string $vaNumber = null, string $trxId = 'TRX123'): void
{
    Http::fake([
        '*/access-token/b2b' => Http::response([
            'accessToken' => 'fake-token',
            'expiresIn' => 900,
        ], 200),
        '*/transfer-va/create-va' => function ($request) use ($vaNumber, $trxId) {
            $body = $request->data();

            return Http::response([
                'responseCode' => '2002700',
                'responseMessage' => 'Successful',
                'virtualAccountData' => [
                    'virtualAccountNo' => $vaNumber ?? ($body['virtualAccountNo'] ?? '96436000000000001'),
                    'trxId' => $trxId === 'TRX123' ? ('TRX-'.($body['trxId'] ?? uniqid())) : $trxId,
                    'expiredDate' => now()->addMinutes(30)->toIso8601String(),
                ],
            ], 200);
        },
        '*/transfer-va/update-va' => Http::response([
            'responseCode' => '2002800',
            'responseMessage' => 'Successful',
            'virtualAccountData' => [
                'virtualAccountNo' => $vaNumber ?? '96436000000000001',
                'trxId' => $trxId,
                'expiredDate' => now()->addMinutes(30)->toIso8601String(),
            ],
        ], 200),
        '*/transfer-va/inquiry-va' => Http::response([
            'responseCode' => '4043012',
            'responseMessage' => 'Bill not found',
        ], 200),
    ]);
}

it('menyertakan currentAccountNo dari payment method saat create VA', function (): void {
    $cooperative = btnGatewayCooperative('btn1');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '1234567890');
    $transaction = btnSavingTransaction($member, $cooperative, 50000, $paymentMethod);

    $vaInfo = VirtualAccountNumberGenerator::primaryForMember($member, '6436');
    fakeBtnHttpSuccess($vaInfo['virtual_account_no']);

    $result = app(BtnVaProvider::class)->initiate(
        $paymentMethod,
        $member,
        $transaction,
        50000,
        'Setoran uji',
        [
            'trx_prefix' => 'SAV'.$transaction->id,
            'payment' => 'SIMPANAN',
            'payment_code' => '001',
            'va_allocation' => $vaInfo,
        ],
    );

    expect($result['success'])->toBeTrue()
        ->and($result['request_payload']['additionalInfo']['currentAccountNo'])->toBe('1234567890')
        ->and($result['request_payload']['additionalInfo']['paymentCode'])->toBe('001')
        ->and($result['request_payload']['partnerServiceId'])->toBe('96436')
        ->and(strlen($result['request_payload']['virtualAccountNo']))->toBe(17);
});

it('menggunakan currentAccountNo berbeda per koperasi', function (): void {
    $coop1 = btnGatewayCooperative('c1');
    $coop2 = btnGatewayCooperative('c2');
    $member1 = btnGatewayMember($coop1, 'Anggota 1');
    $member2 = btnGatewayMember($coop2, 'Anggota 2');
    $pm1 = btnVaPaymentMethod($coop1, '1111111111');
    $pm2 = btnVaPaymentMethod($coop2, '2222222222');
    $trx1 = btnSavingTransaction($member1, $coop1, 50000, $pm1);
    $trx2 = btnSavingTransaction($member2, $coop2, 50000, $pm2);

    fakeBtnHttpSuccess(VirtualAccountNumberGenerator::primaryForMember($member1)['virtual_account_no'], 'T1');
    $r1 = app(BtnVaProvider::class)->initiate($pm1, $member1, $trx1, 10000, 'A', [
        'trx_prefix' => 'SAV'.$trx1->id,
        'va_allocation' => VirtualAccountNumberGenerator::primaryForMember($member1),
    ]);

    Http::fake([
        '*/access-token/b2b' => Http::response(['accessToken' => 'fake-token', 'expiresIn' => 900], 200),
        '*/transfer-va/create-va' => Http::response([
            'responseCode' => '2002700',
            'responseMessage' => 'Successful',
            'virtualAccountData' => [
                'virtualAccountNo' => VirtualAccountNumberGenerator::primaryForMember($member2)['virtual_account_no'],
                'trxId' => 'T2',
                'expiredDate' => now()->addMinutes(30)->toIso8601String(),
            ],
        ], 200),
    ]);

    $r2 = app(BtnVaProvider::class)->initiate($pm2, $member2, $trx2, 20000, 'B', [
        'trx_prefix' => 'SAV'.$trx2->id,
        'va_allocation' => VirtualAccountNumberGenerator::primaryForMember($member2),
    ]);

    expect($r1['request_payload']['additionalInfo']['currentAccountNo'])->toBe('1111111111')
        ->and($r2['request_payload']['additionalInfo']['currentAccountNo'])->toBe('2222222222');
});

it('mengizinkan dua session pending dengan VA berbeda (primary lalu dynamic)', function (): void {
    $cooperative = btnGatewayCooperative('pend');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '5555555555');
    $trx1 = btnSavingTransaction($member, $cooperative, 10000, $paymentMethod);
    $trx2 = btnSavingTransaction($member, $cooperative, 20000, $paymentMethod);

    fakeBtnHttpSuccess();

    $session1 = app(PaymentGatewayService::class)->initiate($paymentMethod, $trx1, $member, 10000);
    $session2 = app(PaymentGatewayService::class)->initiate($paymentMethod, $trx2, $member, 20000);

    expect($session1->status)->toBe(PaymentGatewaySession::STATUS_PENDING)
        ->and($session2->status)->toBe(PaymentGatewaySession::STATUS_PENDING)
        ->and($session1->va_strategy)->toBe('primary')
        ->and($session2->va_strategy)->toBe('dynamic')
        ->and($session1->external_order_id)->not->toBe($session2->external_order_id)
        ->and(strlen((string) $session1->external_order_id))->toBe(17)
        ->and(strlen((string) $session2->external_order_id))->toBe(17);
});

it('men-settle simpanan via callback VA berdasarkan trxId dan idempotent paymentRequestId', function (): void {
    $cooperative = btnGatewayCooperative('cb');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '9999999999');
    $transaction = btnSavingTransaction($member, $cooperative, 75000, $paymentMethod);

    fakeBtnHttpSuccess(null, 'TRX-CB-1');

    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 75000);

    $payload = [
        'partnerServiceId' => $session->partner_service_id,
        'customerNo' => $session->customer_no,
        'virtualAccountNo' => $session->external_order_id,
        'virtualAccountName' => 'ANGGOTA VA',
        'trxId' => $session->external_trx_id,
        'paymentRequestId' => 'PREQ-1',
        'paidAmount' => [
            'value' => '75000.00',
            'currency' => 'IDR',
        ],
        'trxDateTime' => now()->toIso8601String(),
    ];

    $this->postJson('/api/snap/v1/transfer-va/payment', $payload)
        ->assertSuccessful()
        ->assertJsonPath('responseCode', '2002500');

    expect($transaction->fresh()->confirmation_status)->toBe('confirmed')
        ->and($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PAID);

    $second = $this->postJson('/api/snap/v1/transfer-va/payment', $payload);
    $second->assertSuccessful()->assertJsonPath('responseCode', '2002500');

    expect(SavingTransaction::query()->where('id', $transaction->id)->where('confirmation_status', 'confirmed')->count())->toBe(1)
        ->and(PaymentGatewayCallbackEvent::query()->where('payment_request_id', 'PREQ-1')->count())->toBe(1);
});

it('men-settle lewat PaymentGatewayProcessor secara langsung', function (): void {
    $cooperative = btnGatewayCooperative('proc');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '3333333333');
    $transaction = btnSavingTransaction($member, $cooperative, 40000, $paymentMethod);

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
        'external_trx_id' => 'TRX-PROC',
        'amount' => 40000,
        'currency' => 'IDR',
        'status' => PaymentGatewaySession::STATUS_PENDING,
    ]);

    $result = app(PaymentGatewayProcessor::class)->processPaidSession($session, 40000, [
        'source' => 'test',
        'paymentRequestId' => 'PREQ-PROC',
    ]);

    expect($result['success'])->toBeTrue()
        ->and($transaction->fresh()->confirmation_status)->toBe('confirmed')
        ->and($session->fresh()->isPaid())->toBeTrue();
});

it('mengosongkan expiredDate VA jika BTN_VA_EXPIRY_MINUTES tidak diisi', function (): void {
    config(['services.btn.va_expiry_minutes' => 0]);

    $cooperative = btnGatewayCooperative('noexp');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '4444444444');
    $transaction = btnSavingTransaction($member, $cooperative, 15000, $paymentMethod);

    fakeBtnHttpSuccess();

    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 15000);

    expect($session->request_payload['expiredDate'] ?? null)->toBe('')
        ->and($session->expired_at)->toBeNull();
});
