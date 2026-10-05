<?php

use App\Enums\CooperativeType;
use App\Enums\PaymentMode;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Services\PaymentGateway\PaymentGatewayService;
use App\Support\MemberNumberGenerator;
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

    Http::fake([
        '*/access-token/b2b' => Http::response([
            'accessToken' => 'fake-token',
            'expiresIn' => 900,
        ], 200),
        '*/transfer-va/create-va' => function ($request) {
            $body = $request->data();

            return Http::response([
                'responseCode' => '2002700',
                'responseMessage' => 'Successful',
                'virtualAccountData' => [
                    'virtualAccountNo' => $body['virtualAccountNo'],
                    'trxId' => 'TRX-'.uniqid(),
                    'expiredDate' => now()->addMinutes(30)->toIso8601String(),
                ],
            ], 200);
        },
    ]);
});

it('menghasilkan satu primary dan satu dynamic pada dua initiate berurutan', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000099999',
        'name' => 'Koperasi Multi VA',
        'slug' => 'koperasi-multi-va-'.uniqid(),
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'member_number' => MemberNumberGenerator::generate($cooperative->id),
        'nik' => '3201999999999999',
        'full_name' => 'Anggota Multi VA',
        'gender' => 'male',
        'phone' => '081299999999',
        'membership_status' => 'active',
        'join_date' => now()->toDateString(),
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'VA BTN',
        'type' => 'virtual_account',
        'payment_mode' => PaymentMode::Automatic,
        'account_details' => [
            'provider' => 'btn',
            'channel' => 'virtual_account',
            'settlement_account_number' => '8888888888',
        ],
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $makeTrx = function (float $amount) use ($cooperative, $member, $paymentMethod): SavingTransaction {
        $savingType = SavingType::create([
            'cooperative_id' => $cooperative->id,
            'name' => 'Simpanan',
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
            'description' => 'Multi VA',
            'transaction_date' => now()->toDateString(),
        ]);
    };

    $service = app(PaymentGatewayService::class);
    $session1 = $service->initiate($paymentMethod, $makeTrx(10000), $member, 10000);
    $session2 = $service->initiate($paymentMethod, $makeTrx(20000), $member, 20000);

    expect($session1->va_strategy)->toBe('primary')
        ->and($session2->va_strategy)->toBe('dynamic')
        ->and($session1->external_order_id)->not->toBe($session2->external_order_id)
        ->and(PaymentGatewaySession::query()->pending()->forMember($member->id)->count())->toBe(2);

    $payload = $service->toPaymentPayload($session2);
    expect($payload['is_primary_va'])->toBeFalse()
        ->and($payload['va_strategy'])->toBe('dynamic');
});
