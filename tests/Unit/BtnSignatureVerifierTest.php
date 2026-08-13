<?php

use App\Support\BtnSignatureVerifier;
use Illuminate\Http\Request;
use Tests\TestCase;

uses(TestCase::class);

it('memverifikasi callback VA dengan HMAC SHA512', function (): void {
    $apiSecret = 'fb5a4ffd-d7bd-41a8-a253-056ebda149d6';
    $timestamp = '2026-07-16T10:00:00+07:00';
    $body = json_encode(['trxId' => 'TRX-001'], JSON_UNESCAPED_SLASHES);
    $bodyHash = strtolower(hash('sha256', $body));
    $stringToSign = 'POST:/snap/v1/transfer-va/payment:'.$bodyHash.':'.$timestamp;
    $signature = base64_encode(hash_hmac('sha512', $stringToSign, $apiSecret, true));

    $request = Request::create(
        '/api/snap/v1/transfer-va/payment',
        'POST',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json'],
        $body,
    );
    $request->headers->set('X-TIMESTAMP', $timestamp);
    $request->headers->set('X-SIGNATURE', $signature);

    config(['services.btn.api_secret' => $apiSecret]);

    expect(BtnSignatureVerifier::verifyVaPaymentCallback($request))->toBeTrue();
});

it('menolak callback VA dengan signature HMAC tidak valid', function (): void {
    $request = Request::create(
        '/api/snap/v1/transfer-va/payment',
        'POST',
        [],
        [],
        [],
        ['CONTENT_TYPE' => 'application/json'],
        json_encode(['trxId' => 'TRX-001']),
    );
    $request->headers->set('X-TIMESTAMP', '2026-07-16T10:00:00+07:00');
    $request->headers->set('X-SIGNATURE', 'invalid-signature');

    config(['services.btn.api_secret' => 'test-secret']);

    expect(BtnSignatureVerifier::verifyVaPaymentCallback($request))->toBeFalse();
});

it('memverifikasi signature RSA inbound dari BTN', function (): void {
    $key = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);

    openssl_pkey_export($key, $privateKeyPem);
    $publicKeyDetails = openssl_pkey_get_details($key);
    $publicKeyPem = $publicKeyDetails['key'];

    $publicKeyPath = storage_path('keys/btn_rsa_test_public.pem');
    file_put_contents($publicKeyPath, $publicKeyPem);

    $timestamp = '2026-07-16T10:00:00+07:00';
    $body = json_encode(['originalReferenceNo' => 'REF-001'], JSON_UNESCAPED_SLASHES);
    $path = '/snap/v1/qr/qr-mpm-notify';
    $bodyHash = strtolower(hash('sha256', $body));
    $stringToSign = 'POST:'.$path.':'.$bodyHash.':'.$timestamp;

    $privateKey = openssl_pkey_get_private($privateKeyPem);
    openssl_sign($stringToSign, $signatureBinary, $privateKey, OPENSSL_ALGO_SHA256);
    $signature = base64_encode($signatureBinary);

    expect(BtnSignatureVerifier::verifyRsaSignature(
        rawBody: $body,
        timestamp: $timestamp,
        signature: $signature,
        httpMethod: 'POST',
        path: $path,
        publicKeyPath: $publicKeyPath,
    ))->toBeTrue();

    @unlink($publicKeyPath);
});

it('menolak signature RSA yang tidak valid', function (): void {
    $key = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);

    $publicKeyDetails = openssl_pkey_get_details($key);
    $publicKeyPath = storage_path('keys/btn_rsa_test_public.pem');
    file_put_contents($publicKeyPath, $publicKeyDetails['key']);

    expect(BtnSignatureVerifier::verifyRsaSignature(
        rawBody: '{"test":true}',
        timestamp: '2026-07-16T10:00:00+07:00',
        signature: base64_encode('invalid'),
        httpMethod: 'POST',
        path: '/snap/v1/qr/qr-mpm-notify',
        publicKeyPath: $publicKeyPath,
    ))->toBeFalse();

    @unlink($publicKeyPath);
});
