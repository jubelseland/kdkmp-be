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
use App\Support\MemberNumberGenerator;
use App\Support\VirtualAccountNumberGenerator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();

    config([
        'services.btn.institution_code' => '6436',
        'services.btn.api_key' => 'test-api-key',
        'services.btn.api_secret' => 'test-api-secret',
        'services.btn.oauth_id' => 'test-oauth-id',
        'services.btn.base_url' => 'https://devapi.btn.co.id/snap/v1',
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
        'member_number' => MemberNumberGenerator::generate($cooperative->id),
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

function fakeBtnHttpSuccess(?string $vaNumber = null, string $trxId = 'TRX123', bool $withInquiry = true): void
{
    $inquiryStub = $withInquiry
        ? ['*/transfer-va/inquiry-va' => Http::response([
            'responseCode' => '4043012',
            'responseMessage' => 'Bill not found',
        ], 200)]
        : [];

    Http::fake($inquiryStub + [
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

it('memverifikasi signature callback VA yang ditandatangani dengan path /api', function (): void {
    config(['services.btn.callback_signature_verification' => true]);
    $cooperative = btnGatewayCooperative('cb-signed');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '1212121212');
    $transaction = btnSavingTransaction($member, $cooperative, 50000, $paymentMethod);
    fakeBtnHttpSuccess();
    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 50000);

    $body = json_encode([
        'partnerServiceId' => $session->partner_service_id,
        'customerNo' => $session->customer_no,
        'virtualAccountNo' => $session->external_order_id,
        'trxId' => $session->external_trx_id,
        'paymentRequestId' => 'PREQ-SIGNED-1',
        'paidAmount' => ['value' => '50000.00', 'currency' => 'IDR'],
    ], JSON_UNESCAPED_SLASHES);
    $timestamp = now()->toIso8601String();
    $sign = fn (string $path): string => base64_encode(hash_hmac(
        'sha512',
        'POST:'.$path.':'.strtolower(hash('sha256', $body)).':'.$timestamp,
        'test-api-secret',
        true,
    ));
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_TIMESTAMP' => $timestamp];

    $this->call('POST', '/api/snap/v1/transfer-va/payment', [], [], [], $server + ['HTTP_X_SIGNATURE' => 'invalid'], $body)
        ->assertUnauthorized()
        ->assertJsonPath('responseCode', '4012501');

    $this->call('POST', '/api/snap/v1/transfer-va/payment', [], [], [], $server + ['HTTP_X_SIGNATURE' => $sign('/api/snap/v1/transfer-va/payment')], $body)
        ->assertSuccessful()
        ->assertJsonPath('responseCode', '2002500');

    expect($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PAID);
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

it('menolak settlement langsung jika nominal berbeda', function (): void {
    $cooperative = btnGatewayCooperative('mismatch');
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
        'external_trx_id' => 'TRX-MISMATCH',
        'amount' => '40000.00',
        'currency' => 'IDR',
        'status' => PaymentGatewaySession::STATUS_PENDING,
    ]);

    $result = app(PaymentGatewayProcessor::class)->processPaidSession($session, '40000.01');

    expect($result['success'])->toBeFalse()
        ->and($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PENDING)
        ->and($transaction->fresh()->confirmation_status)->toBe('pending');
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

it('memakai session dan trxId yang sama tetapi X-EXTERNAL-ID unik per request ketika create VA dicoba ulang', function (): void {
    config(['services.btn.retry_delays_ms' => [0, 0]]);
    $cooperative = btnGatewayCooperative('retry');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '7777777777');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    $vaNumber = VirtualAccountNumberGenerator::primaryForMember($member)['virtual_account_no'];
    $createSequence = Http::sequence()
        ->push(['responseCode' => '5002700', 'responseMessage' => 'Temporary error'], 500)
        ->push(['responseCode' => '5002700', 'responseMessage' => 'Temporary error'], 500)
        ->push(['responseCode' => '5002700', 'responseMessage' => 'Temporary error'], 500)
        ->push([
            'responseCode' => '2002700',
            'responseMessage' => 'Successful',
            'virtualAccountData' => [
                'virtualAccountNo' => $vaNumber,
                'trxId' => 'TRX-RETRY-STABLE',
                'expiredDate' => '',
            ],
        ], 200);

    Http::fake([
        '*/access-token/b2b' => Http::response(['accessToken' => 'retry-token', 'expiresIn' => 900]),
        '*/transfer-va/create-va' => $createSequence,
    ]);

    $first = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $second = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $createRequests = collect(Http::recorded())
        ->filter(fn (array $pair): bool => str_contains($pair[0]->url(), '/transfer-va/create-va'))
        ->map(fn (array $pair) => $pair[0])
        ->values();
    $externalIds = $createRequests->map(fn ($request): ?string => $request->header('X-EXTERNAL-ID')[0] ?? null);
    $trxIds = $createRequests->map(fn ($request): ?string => $request['trxId'])->unique();

    expect($first->status)->toBe(PaymentGatewaySession::STATUS_FAILED)
        ->and($second->status)->toBe(PaymentGatewaySession::STATUS_PENDING)
        ->and($second->id)->toBe($first->id)
        ->and($createRequests)->toHaveCount(4)
        ->and($externalIds->unique())->toHaveCount(4)
        ->and($externalIds->every(fn (?string $id): bool => (bool) preg_match('/^[A-Z0-9]{16}$/', (string) $id)))->toBeTrue()
        ->and($trxIds)->toHaveCount(1)
        ->and(strlen((string) $trxIds->first()))->toBeLessThanOrEqual(19)
        ->and($second->attempt_count)->toBe(2);
});

it('memperbarui nominal dan expiry VA pending melalui update-va', function (): void {
    $cooperative = btnGatewayCooperative('update');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '8888888888');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    fakeBtnHttpSuccess();
    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $newExpiry = now()->addHours(2)->startOfSecond();

    Http::fake([
        '*/transfer-va/update-va' => function ($request) use ($session, $newExpiry) {
            $body = $request->data();

            expect($request['virtualAccountNo'])->toBe($session->external_order_id)
                ->and($request['trxId'])->toBe($session->external_trx_id)
                ->and(data_get($body, 'totalAmount.value'))->toBe('30000.00')
                ->and($request['expiredDate'])->toBe($newExpiry->toIso8601String())
                ->and($request->header('X-EXTERNAL-ID')[0] ?? null)->toMatch('/^U[A-Z0-9]{15}$/');

            return Http::response([
                'responseCode' => '2002800',
                'responseMessage' => 'Successful',
                'virtualAccountData' => [
                    'virtualAccountNo' => $body['virtualAccountNo'],
                    'trxId' => $body['trxId'],
                    'expiredDate' => $newExpiry->toIso8601String(),
                ],
            ]);
        },
    ]);

    $updated = app(PaymentGatewayService::class)->updateVirtualAccount(
        $session,
        amount: '30000.00',
        expiresAt: $newExpiry,
    );

    expect($updated->status)->toBe(PaymentGatewaySession::STATUS_PENDING)
        ->and($updated->amount)->toBe('30000.00')
        ->and($updated->expired_at?->equalTo($newExpiry))->toBeTrue()
        ->and($updated->provider_status)->toBe('updated');
});

it('mempertahankan sibling_payable_ids saat VA diperbarui', function (): void {
    $cooperative = btnGatewayCooperative('update-sibling');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '7777777777');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    fakeBtnHttpSuccess();
    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $session->update([
        'request_payload' => array_merge($session->request_payload ?? [], ['sibling_payable_ids' => [101, 102]]),
    ]);

    Http::fake([
        '*/transfer-va/update-va' => fn ($request) => Http::response([
            'responseCode' => '2002800',
            'responseMessage' => 'Successful',
            'virtualAccountData' => [
                'virtualAccountNo' => $request['virtualAccountNo'],
                'trxId' => $request['trxId'],
            ],
        ]),
    ]);

    $updated = app(PaymentGatewayService::class)->updateVirtualAccount($session->fresh(), amount: '30000.00');

    expect($updated->amount)->toBe('30000.00')
        ->and(data_get($updated->request_payload, 'sibling_payable_ids'))->toBe([101, 102])
        ->and(data_get($updated->request_payload, 'totalAmount.value'))->toBe('30000.00');
});

it('meng-expire session lokal yang lewat expired_at tanpa inquiry BTN', function (): void {
    config(['services.btn.inquiry_settlement_enabled' => false, 'services.btn.va_expiry_grace_seconds' => 60]);
    $cooperative = btnGatewayCooperative('expire-local');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '6666666666');
    fakeBtnHttpSuccess();
    $pastDue = app(PaymentGatewayService::class)->initiate(
        $paymentMethod,
        btnSavingTransaction($member, $cooperative, 25000, $paymentMethod),
        $member,
        25000,
    );
    $withinGrace = app(PaymentGatewayService::class)->initiate(
        $paymentMethod,
        btnSavingTransaction($member, $cooperative, 30000, $paymentMethod),
        $member,
        30000,
    );
    $pastDue->update(['expired_at' => now()->subMinutes(5)]);
    $withinGrace->update(['expired_at' => now()->subSeconds(10)]);

    $this->artisan('payments:expire-gateway-sessions')->assertSuccessful();

    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/transfer-va/inquiry-va'));
    expect($pastDue->fresh()->status)->toBe(PaymentGatewaySession::STATUS_EXPIRED)
        ->and($pastDue->fresh()->idempotency_key)->toBeNull()
        ->and($withinGrace->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PENDING);
});

it('meng-expire session saat polling status walau inquiry BTN masih aktif', function (): void {
    $cooperative = btnGatewayCooperative('expire-poll');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '5555555555');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    fakeBtnHttpSuccess();
    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $session->update(['expired_at' => now()->subMinutes(5)]);

    Http::fake([
        '*/transfer-va/inquiry-va' => Http::response(['responseCode' => '2002400', 'virtualAccountData' => []]),
    ]);

    $result = app(PaymentGatewayProcessor::class)->inquireAndSettle($session->fresh());

    expect($result['status'])->toBe(PaymentGatewaySession::STATUS_EXPIRED)
        ->and($result['session']->status)->toBe(PaymentGatewaySession::STATUS_EXPIRED);
});

it('membatalkan transaksi dan menolak VA baru saat initiate ulang payable yang VA-nya sudah expired', function (): void {
    $cooperative = btnGatewayCooperative('expire-reinit');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '4444444444');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    fakeBtnHttpSuccess();
    $first = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $first->update(['expired_at' => now()->subMinutes(5)]);

    expect(fn () => app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000))
        ->toThrow(RuntimeException::class, 'Transaksi tidak lagi menunggu pembayaran');

    expect($first->fresh()->status)->toBe(PaymentGatewaySession::STATUS_EXPIRED)
        ->and($transaction->fresh()->confirmation_status)->toBe('cancelled')
        ->and(PaymentGatewaySession::query()->where('payable_id', $transaction->id)->count())->toBe(1);
});

it('membatalkan transaksi simpanan saat command expire memproses VA kedaluwarsa', function (): void {
    config(['services.btn.inquiry_settlement_enabled' => false]);
    $cooperative = btnGatewayCooperative('expire-cancel');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '4545454545');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    fakeBtnHttpSuccess();
    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $session->update(['expired_at' => now()->subMinutes(5)]);

    $this->artisan('payments:expire-gateway-sessions')->assertSuccessful();

    expect($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_EXPIRED)
        ->and($transaction->fresh()->confirmation_status)->toBe('cancelled')
        ->and($transaction->fresh()->rejection_reason)->toBe('Virtual Account kedaluwarsa sebelum dibayar.');
});

it('memakai VA yang sudah terbuat di BTN saat retry create ditolak duplikat', function (): void {
    config(['services.btn.retry_delays_ms' => [0]]);
    $cooperative = btnGatewayCooperative('retry-adopt');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '3333333333');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);

    Http::fake([
        '*/access-token/b2b' => Http::response(['accessToken' => 'adopt-token', 'expiresIn' => 900]),
        '*/transfer-va/create-va' => Http::sequence()
            ->pushStatus(504)
            ->push(['responseCode' => '4092701', 'responseMessage' => 'Duplicate trxId'], 409),
        '*/transfer-va/inquiry-va' => fn ($request) => Http::response([
            'responseCode' => '2003000',
            'responseMessage' => 'Successful',
            'virtualAccountData' => [
                'virtualAccountNo' => $request['virtualAccountNo'],
                'trxId' => $request['trxId'],
                'totalAmount' => ['value' => '25000.00', 'currency' => 'IDR'],
                'expiredDate' => now()->addMinutes(20)->startOfSecond()->toIso8601String(),
            ],
        ]),
    ]);

    $first = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $second = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);

    expect($first->status)->toBe(PaymentGatewaySession::STATUS_FAILED)
        ->and($second->id)->toBe($first->id)
        ->and($second->status)->toBe(PaymentGatewaySession::STATUS_PENDING)
        ->and($second->provider_status)->toBe('recovered')
        ->and($second->expired_at?->isFuture())->toBeTrue();
});

it('tetap gagal saat retry create ditolak dan VA di BTN berbeda nominal', function (): void {
    config(['services.btn.retry_delays_ms' => [0]]);
    $cooperative = btnGatewayCooperative('retry-mismatch');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '2222222222');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);

    Http::fake([
        '*/access-token/b2b' => Http::response(['accessToken' => 'mismatch-token', 'expiresIn' => 900]),
        '*/transfer-va/create-va' => Http::response(['responseCode' => '4092701', 'responseMessage' => 'Duplicate'], 409),
        '*/transfer-va/inquiry-va' => fn ($request) => Http::response([
            'responseCode' => '2003000',
            'virtualAccountData' => [
                'trxId' => $request['trxId'],
                'totalAmount' => ['value' => '99000.00', 'currency' => 'IDR'],
            ],
        ]),
    ]);

    app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $second = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);

    expect($second->status)->toBe(PaymentGatewaySession::STATUS_FAILED)
        ->and($second->attempt_count)->toBe(2);
});

it('mengirim X-EXTERNAL-ID 16 alfanumerik saat inquiry VA', function (): void {
    $cooperative = btnGatewayCooperative('inq-extid');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '1111111111');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    fakeBtnHttpSuccess();
    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);

    app(BtnVaProvider::class)->inquire($session);

    Http::assertSent(fn ($request): bool => str_contains($request->url(), '/transfer-va/inquiry-va')
        && preg_match('/^I[A-Z0-9]{15}$/', $request->header('X-EXTERNAL-ID')[0] ?? '') === 1);
});

it('menolak update VA yang tidak lagi pending', function (): void {
    $cooperative = btnGatewayCooperative('update-paid');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '9999999999');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    fakeBtnHttpSuccess();
    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $session->update(['status' => PaymentGatewaySession::STATUS_PAID, 'paid_at' => now()]);

    expect(fn () => app(PaymentGatewayService::class)->updateVirtualAccount($session, '30000.00'))
        ->toThrow(RuntimeException::class, 'Hanya Virtual Account berstatus pending');
});

function btnPendingSessionForInquiry(string $suffix, string $settlementAccount): array
{
    config(['services.btn.inquiry_settlement_enabled' => true]);
    $cooperative = btnGatewayCooperative($suffix);
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, $settlementAccount);
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    fakeBtnHttpSuccess(withInquiry: false);
    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);

    return [$session, $transaction];
}

it('men-settle lewat inquiry saat BTN membalas Paid Bill tanpa data nominal', function (): void {
    [$session, $transaction] = btnPendingSessionForInquiry('inq-paid-bill', '1010101010');
    Http::fake(['*/transfer-va/inquiry-va' => Http::response(['responseCode' => '4043014', 'responseMessage' => 'Paid Bill'], 404)]);

    $result = app(PaymentGatewayProcessor::class)->inquireAndSettle($session->fresh());

    expect($result['status'])->toBe(PaymentGatewaySession::STATUS_PAID)
        ->and($transaction->fresh()->confirmation_status)->toBe('confirmed');
});

it('men-settle lewat inquiry saat respons sukses memiliki paymentDate dan totalAmount', function (): void {
    [$session, $transaction] = btnPendingSessionForInquiry('inq-payment-date', '2020202020');
    Http::fake(['*/transfer-va/inquiry-va' => fn ($request) => Http::response([
        'responseCode' => '2003000',
        'virtualAccountData' => [
            'trxId' => $request['trxId'],
            'totalAmount' => ['value' => '25000.00', 'currency' => 'IDR'],
            'paidBill' => '0',
            'paymentDate' => now()->toIso8601String(),
        ],
    ])]);

    $result = app(PaymentGatewayProcessor::class)->inquireAndSettle($session->fresh());

    expect($result['status'])->toBe(PaymentGatewaySession::STATUS_PAID)
        ->and($transaction->fresh()->confirmation_status)->toBe('confirmed');
});

it('tidak men-settle lewat inquiry saat trxId BTN berbeda', function (): void {
    [$session, $transaction] = btnPendingSessionForInquiry('inq-trx-mismatch', '3030303030');
    Http::fake(['*/transfer-va/inquiry-va' => Http::response([
        'responseCode' => '2003000',
        'virtualAccountData' => [
            'trxId' => 'TRXLAINNYA0000000',
            'totalAmount' => ['value' => '25000.00', 'currency' => 'IDR'],
            'paymentDate' => now()->toIso8601String(),
        ],
    ])]);

    $result = app(PaymentGatewayProcessor::class)->inquireAndSettle($session->fresh());

    expect($result['success'])->toBeFalse()
        ->and($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PENDING)
        ->and($transaction->fresh()->confirmation_status)->toBe('pending');
});

it('tidak meng-expire session saat inquiry BTN belum menemukan VA', function (): void {
    [$session] = btnPendingSessionForInquiry('inq-not-found', '4040404040');
    Http::fake(['*/transfer-va/inquiry-va' => Http::response(['responseCode' => '4043012', 'responseMessage' => 'Bill not found'], 404)]);

    app(PaymentGatewayProcessor::class)->inquireAndSettle($session->fresh());

    expect($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PENDING)
        ->and($session->fresh()->provider_status)->toBe('not_found');
});

it('tidak memanggil inquiry BTN lagi dalam jeda minimal', function (): void {
    [$session] = btnPendingSessionForInquiry('inq-throttle', '5050505050');
    config(['services.btn.inquiry_min_interval_seconds' => 30]);
    Http::fake(['*/transfer-va/inquiry-va' => Http::response(['responseCode' => '2003000', 'virtualAccountData' => []])]);

    app(PaymentGatewayProcessor::class)->inquireAndSettle($session->fresh());
    app(PaymentGatewayProcessor::class)->inquireAndSettle($session->fresh());

    expect(collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), '/transfer-va/inquiry-va')))
        ->toHaveCount(1);
});

it('command fallback men-settle VA pending yang callback-nya tidak terkirim', function (): void {
    [$session, $transaction] = btnPendingSessionForInquiry('inq-command', '6060606060');
    $fresh = btnPendingSessionForInquiry('inq-command-fresh', '7070707070')[0];
    $session->forceFill(['created_at' => now()->subMinutes(10)])->save();
    Http::fake(['*/transfer-va/inquiry-va' => Http::response(['responseCode' => '4043014', 'responseMessage' => 'Paid Bill'], 404)]);

    $this->artisan('payments:inquire-pending-gateway-sessions')->assertSuccessful();

    expect($session->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PAID)
        ->and($transaction->fresh()->confirmation_status)->toBe('confirmed')
        ->and($fresh->fresh()->status)->toBe(PaymentGatewaySession::STATUS_PENDING);
});

it('command fallback dilewati saat inquiry settlement dinonaktifkan', function (): void {
    [$session] = btnPendingSessionForInquiry('inq-command-off', '8080808080');
    $session->forceFill(['created_at' => now()->subMinutes(10)])->save();
    config(['services.btn.inquiry_settlement_enabled' => false]);

    $this->artisan('payments:inquire-pending-gateway-sessions')
        ->expectsOutputToContain('dilewati')
        ->assertSuccessful();

    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/transfer-va/inquiry-va'));
});

it('meng-expire beberapa session lewat inquiry BTN tanpa lazy loading payment method', function (): void {
    [$first] = btnPendingSessionForInquiry('expire-batch-a', '8080808080');
    [$second] = btnPendingSessionForInquiry('expire-batch-b', '9090909090');
    $first->update(['expired_at' => now()->subMinutes(5)]);
    $second->update(['expired_at' => now()->subMinutes(5)]);
    Http::fake(['*/transfer-va/inquiry-va' => Http::response(['responseCode' => '4043012', 'responseMessage' => 'Bill not found'], 404)]);

    $this->artisan('payments:expire-gateway-sessions')->assertSuccessful();

    expect($first->fresh()->status)->toBe(PaymentGatewaySession::STATUS_EXPIRED)
        ->and($second->fresh()->status)->toBe(PaymentGatewaySession::STATUS_EXPIRED);
});

it('mengirim additionalInfo sesuai spesifikasi BTN dengan batas panjang field', function (): void {
    $cooperative = btnGatewayCooperative('spec-len');
    $member = btnGatewayMember($cooperative, 'Muhammad Abdurrahman Wahid Al-Ghifari Nasution');
    $paymentMethod = btnVaPaymentMethod($cooperative, '1234567890123456');
    $transaction = btnSavingTransaction($member, $cooperative, 50000, $paymentMethod);
    fakeBtnHttpSuccess();

    $session = app(PaymentGatewayService::class)->initiate(
        $paymentMethod,
        $transaction,
        $member,
        50000,
        str_repeat('Pembayaran simpanan sukarela bulan Oktober ', 3),
    );
    $payload = $session->request_payload;

    expect($session->status)->toBe(PaymentGatewaySession::STATUS_PENDING)
        ->and(array_keys($payload['additionalInfo']))->toEqualCanonicalizing(['description', 'payment', 'paymentCode', 'currentAccountNo'])
        ->and(mb_strlen($payload['additionalInfo']['description']))->toBeLessThanOrEqual(60)
        ->and($payload['additionalInfo']['description'])->toStartWith($transaction->reference_number)
        ->and(mb_strlen($payload['additionalInfo']['payment']))->toBeLessThanOrEqual(40)
        ->and(mb_strlen($payload['additionalInfo']['paymentCode']))->toBeLessThanOrEqual(11)
        ->and($payload['additionalInfo']['currentAccountNo'])->toBe('1234567890123456')
        ->and($payload['virtualAccountName'])->toBe('MUHAMMAD ABDURRAHMAN WAHID AL-')
        ->and(mb_strlen($payload['virtualAccountName']))->toBeLessThanOrEqual(30)
        ->and(strlen($payload['trxId']))->toBeLessThanOrEqual(19);
});

it('menolak create VA bila rekening settlement tidak sesuai format BTN', function (string $settlementAccount): void {
    $cooperative = btnGatewayCooperative('spec-acc-'.md5($settlementAccount));
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, $settlementAccount);
    $transaction = btnSavingTransaction($member, $cooperative, 50000, $paymentMethod);
    fakeBtnHttpSuccess();

    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 50000);

    expect($session->status)->toBe(PaymentGatewaySession::STATUS_FAILED)
        ->and($session->failure_message)->toContain('maksimal 16 digit');
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/transfer-va/create-va'));
})->with([
    'lebih dari 16 digit' => ['12345678901234567'],
    'mengandung tanda baca' => ['123-456-7890'],
]);

it('membersihkan additionalInfo lama saat update VA', function (): void {
    $cooperative = btnGatewayCooperative('spec-update');
    $member = btnGatewayMember($cooperative);
    $paymentMethod = btnVaPaymentMethod($cooperative, '5656565656');
    $transaction = btnSavingTransaction($member, $cooperative, 25000, $paymentMethod);
    fakeBtnHttpSuccess();
    $session = app(PaymentGatewayService::class)->initiate($paymentMethod, $transaction, $member, 25000);
    $session->update(['request_payload' => array_merge($session->request_payload, [
        'additionalInfo' => [
            'description' => str_repeat('deskripsi lama sangat panjang ', 5),
            'payment' => 'SIMPANAN',
            'paymentCode' => '001',
            'currentAccountNo' => '5656565656',
            'member_number' => '272003260111',
            'reference_number' => 'REF-LAMA',
        ],
    ])]);

    Http::fake(['*/transfer-va/update-va' => fn ($request) => Http::response([
        'responseCode' => '2002800',
        'virtualAccountData' => ['virtualAccountNo' => $request['virtualAccountNo'], 'trxId' => $request['trxId']],
    ])]);

    app(PaymentGatewayService::class)->updateVirtualAccount($session->fresh(), amount: '30000.00');

    Http::assertSent(function ($request): bool {
        if (! str_contains($request->url(), '/transfer-va/update-va')) {
            return false;
        }

        $additionalInfo = $request['additionalInfo'];

        return array_keys($additionalInfo) === ['description', 'payment', 'paymentCode', 'currentAccountNo']
            && mb_strlen($additionalInfo['description']) <= 60;
    });
});
