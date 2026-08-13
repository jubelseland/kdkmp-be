<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class BtnSignatureVerifier
{
    /**
     * Verifikasi callback VA BTN (skema HMAC-SHA512 + Client Secret).
     */
    public static function verifyVaPaymentCallback(Request $request): bool
    {
        $timestamp = $request->header('X-TIMESTAMP');
        $signature = $request->header('X-SIGNATURE');
        $apiSecret = (string) config('services.btn.api_secret');

        if (! is_string($timestamp) || ! is_string($signature) || $apiSecret === '') {
            return false;
        }

        return self::verifyHmacSignature(
            rawBody: $request->getContent(),
            timestamp: $timestamp,
            signature: $signature,
            httpMethod: 'POST',
            path: '/snap/v1/transfer-va/payment',
            apiSecret: $apiSecret,
        );
    }

    /**
     * Verifikasi request inbound BTN yang ditandatangani RSA (SHA256withRSA).
     *
     * Dipakai untuk endpoint seperti QRIS notify; BTN men-sign dengan private key BTN,
     * merchant memverifikasi dengan public key BTN.
     */
    public static function verifyRsaSignature(
        string $rawBody,
        string $timestamp,
        string $signature,
        string $httpMethod,
        string $path,
        ?string $publicKeyPath = null,
    ): bool {
        $publicKeyPath ??= (string) config('services.btn.public_key_path');

        if ($publicKeyPath === '' || ! file_exists($publicKeyPath)) {
            Log::warning('BTN RSA Verify - Public key tidak ditemukan', [
                'path' => $publicKeyPath,
            ]);

            return false;
        }

        $publicKeyPem = file_get_contents($publicKeyPath);
        $publicKey = openssl_pkey_get_public((string) $publicKeyPem);

        if ($publicKey === false) {
            Log::error('BTN RSA Verify - Public key tidak valid');

            return false;
        }

        $bodyHash = strtolower(hash('sha256', $rawBody));
        $stringToSign = strtoupper($httpMethod).':'.$path.':'.$bodyHash.':'.$timestamp;
        $signatureDecoded = base64_decode($signature, true);

        if ($signatureDecoded === false) {
            return false;
        }

        $result = openssl_verify($stringToSign, $signatureDecoded, $publicKey, OPENSSL_ALGO_SHA256);

        return $result === 1;
    }

    public static function verifyHmacSignature(
        string $rawBody,
        string $timestamp,
        string $signature,
        string $httpMethod,
        string $path,
        string $apiSecret,
    ): bool {
        $bodyHash = strtolower(hash('sha256', $rawBody));
        $stringToSign = strtoupper($httpMethod).':'.$path.':'.$bodyHash.':'.$timestamp;
        $expectedSignature = base64_encode(hash_hmac('sha512', $stringToSign, $apiSecret, true));

        return hash_equals($expectedSignature, $signature);
    }
}
