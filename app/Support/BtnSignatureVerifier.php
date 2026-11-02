<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class BtnSignatureVerifier
{
    /**
     * Verifikasi callback VA BTN. Signature 64 byte = HMAC-SHA512 (Client Secret);
     * selain itu dianggap RSA SHA256withRSA (public key BTN).
     */
    public static function verifyVaPaymentCallback(Request $request): bool
    {
        $timestamp = $request->header('X-TIMESTAMP');
        $signature = $request->header('X-SIGNATURE');
        $apiSecret = (string) config('services.btn.api_secret');

        if (! is_string($timestamp) || ! is_string($signature)) {
            return false;
        }

        try {
            $signedAt = CarbonImmutable::parse($timestamp);
        } catch (\Throwable) {
            return false;
        }

        $maxSkew = max(0, (int) config('services.btn.callback_max_skew_seconds', 300));
        if ($signedAt->diffInSeconds(now(), true) > $maxSkew) {
            return false;
        }

        $candidatePaths = self::vaPaymentCallbackCandidatePaths($request);
        $isHmacSignature = strlen((string) base64_decode($signature, true)) === 64;

        foreach ($candidatePaths as $path) {
            $isValid = $isHmacSignature
                ? $apiSecret !== '' && self::verifyHmacSignature(
                    rawBody: $request->getContent(),
                    timestamp: $timestamp,
                    signature: $signature,
                    httpMethod: 'POST',
                    path: $path,
                    apiSecret: $apiSecret,
                )
                : self::verifyRsaSignature(
                    rawBody: $request->getContent(),
                    timestamp: $timestamp,
                    signature: $signature,
                    httpMethod: 'POST',
                    path: $path,
                );

            if ($isValid) {
                return true;
            }
        }

        Log::warning('BTN VA Callback - Invalid Signature', [
            'scheme' => $isHmacSignature ? 'hmac-sha512' : 'rsa-sha256',
            'candidate_paths' => $candidatePaths,
        ]);

        return false;
    }

    /**
     * EndpointUrl yang mungkin ditandatangani BTN: path request sebenarnya (termasuk prefix /api
     * dan subpath aplikasi) serta path kanonik SNAP tanpa prefix aplikasi.
     *
     * @return list<string>
     */
    private static function vaPaymentCallbackCandidatePaths(Request $request): array
    {
        return array_values(array_unique(array_filter([
            (string) parse_url($request->getRequestUri(), PHP_URL_PATH),
            $request->getPathInfo(),
            '/snap/v1/transfer-va/payment',
        ])));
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
