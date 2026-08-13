<?php

namespace App\Services\PaymentGateway\Providers\Btn;

use App\Contracts\PaymentGatewayProvider;
use App\Helpers\Money;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Support\VirtualAccountNumberGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BtnVaProvider implements PaymentGatewayProvider
{
    private string $baseUrl;

    private string $institutionCode;

    private string $apiKey;

    private string $apiSecret;

    private string $oauthId;

    private string $privateKeyPath;

    private string $channelId;

    private int $vaExpiryMinutes;

    public function __construct()
    {
        $this->baseUrl = (string) config('services.btn.base_url');
        $this->institutionCode = (string) config('services.btn.institution_code', '6436');
        $this->apiKey = (string) config('services.btn.api_key');
        $this->apiSecret = (string) config('services.btn.api_secret');
        $this->oauthId = (string) config('services.btn.oauth_id');
        $this->privateKeyPath = (string) config('services.btn.private_key_path');
        $this->channelId = (string) config('services.btn.channel_id', '02030');
        $this->vaExpiryMinutes = (int) config('services.btn.va_expiry_minutes', 0);
    }

    public function provider(): string
    {
        return 'btn';
    }

    public function channel(): string
    {
        return 'virtual_account';
    }

    public function initiate(
        PaymentMethod $paymentMethod,
        Member $member,
        Model $payable,
        float $amount,
        string $description,
        array $metadata = [],
    ): array {
        $currentAccountNo = (string) data_get($paymentMethod->account_details, 'settlement_account_number', '');

        if ($currentAccountNo === '') {
            return [
                'success' => false,
                'error' => 'Rekening settlement BTN belum dikonfigurasi pada metode pembayaran.',
            ];
        }

        $vaInfo = $metadata['va_allocation'] ?? VirtualAccountNumberGenerator::primaryForMember($member, $this->institutionCode);
        $trxPrefix = (string) ($metadata['trx_prefix'] ?? 'KDP'.$payable->getKey());
        $paymentLabel = (string) ($metadata['payment'] ?? 'PEMBAYARAN');
        $paymentCode = (string) ($metadata['payment_code'] ?? '000');
        $additionalInfo = array_merge([
            'description' => $description,
            'payment' => $paymentLabel,
            'paymentCode' => $paymentCode,
            'currentAccountNo' => $currentAccountNo,
            'member_number' => $member->member_number,
        ], $metadata['additional_info'] ?? []);

        $existingTrxId = $metadata['existing_trx_id'] ?? null;

        if (is_string($existingTrxId) && $existingTrxId !== '') {
            return $this->sendUpdateVARequest(
                $member,
                $amount,
                $existingTrxId,
                $vaInfo,
                $description,
                $additionalInfo,
            );
        }

        $trxId = $trxPrefix.time().substr((string) $payable->getKey(), -4);

        return $this->sendCreateVARequest(
            member: $member,
            amount: $amount,
            trxId: $trxId,
            vaInfo: $vaInfo,
            description: $description,
            additionalInfo: $additionalInfo,
        );
    }

    public function inquire(PaymentGatewaySession $session): array
    {
        $vaNumber = (string) $session->external_order_id;
        $customerNo = (string) ($session->customer_no ?: (
            strlen($vaNumber) > 5 ? substr($vaNumber, 5) : ''
        ));
        $partnerServiceId = (string) ($session->partner_service_id ?: (
            strlen($vaNumber) >= 5 ? substr($vaNumber, 0, 5) : ''
        ));

        return $this->executeInquiryRequest(
            partnerServiceId: $partnerServiceId,
            customerNo: $customerNo,
            virtualAccountNo: $vaNumber,
            trxId: $session->external_trx_id,
        );
    }

    /**
     * @param  array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy?: string
     * }  $vaInfo
     * @param  array<string, mixed>  $additionalInfo
     * @return array{
     *     success: bool,
     *     external_order_id?: string,
     *     external_trx_id?: string,
     *     expired_at?: string|null,
     *     customer_no?: string,
     *     partner_service_id?: string,
     *     va_strategy?: string,
     *     raw_response?: array<string, mixed>,
     *     request_payload?: array<string, mixed>,
     *     error?: string,
     *     status?: int
     * }
     */
    private function sendCreateVARequest(
        Member $member,
        float $amount,
        string $trxId,
        array $vaInfo,
        string $description,
        array $additionalInfo,
    ): array {
        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['success' => false, 'error' => 'Gagal mendapatkan access token BTN.'];
            }

            $timestamp = now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
            $expiredDate = $this->expiredDate();

            $requestBody = [
                'partnerServiceId' => $vaInfo['partner_service_id'],
                'customerNo' => $vaInfo['customer_no'],
                'virtualAccountNo' => $vaInfo['virtual_account_no'],
                'virtualAccountName' => strtoupper(mb_substr((string) $member->full_name, 0, 20)),
                'trxId' => $trxId,
                'totalAmount' => [
                    'value' => Money::formatBtnAmount($amount),
                    'currency' => 'IDR',
                ],
                'virtualAccountTrxType' => 'F',
                'expiredDate' => $expiredDate,
                'additionalInfo' => array_merge([
                    'description' => $description,
                    'payment' => 'PEMBAYARAN',
                    'paymentCode' => '000',
                    'currentAccountNo' => '',
                ], $additionalInfo),
            ];

            $response = $this->sendSignedPost('/transfer-va/create-va', $requestBody, $accessToken, $trxId, $timestamp);
            $responseData = $response->json() ?? [];

            Log::info('BTN Create VA Response', [
                'status' => $response->status(),
                'response' => $responseData,
            ]);

            if ($this->isBtnSuccess($responseData) && isset($responseData['virtualAccountData'])) {
                $vaData = $responseData['virtualAccountData'];

                return [
                    'success' => true,
                    'external_order_id' => (string) ($vaData['virtualAccountNo'] ?? $vaInfo['virtual_account_no']),
                    'external_trx_id' => (string) $vaData['trxId'],
                    'expired_at' => $this->resolvedExpiredAt($vaData['expiredDate'] ?? null, $expiredDate),
                    'customer_no' => $vaInfo['customer_no'],
                    'partner_service_id' => $vaInfo['partner_service_id'],
                    'va_strategy' => $vaInfo['va_strategy'] ?? VirtualAccountNumberGenerator::STRATEGY_PRIMARY,
                    'raw_response' => $responseData,
                    'request_payload' => $requestBody,
                ];
            }

            return [
                'success' => false,
                'status' => $response->status(),
                'error' => $responseData['responseMessage'] ?? 'Gagal membuat Virtual Account BTN.',
                'raw_response' => $responseData,
                'request_payload' => $requestBody,
            ];
        } catch (\Throwable $e) {
            Log::error('BTN Create VA Exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'error' => 'Terjadi kesalahan sistem saat membuat Virtual Account.'];
        }
    }

    /**
     * Update hanya untuk retry session yang sama (idempotency), bukan transaksi baru.
     *
     * @param  array{
     *     partner_service_id: string,
     *     customer_no: string,
     *     virtual_account_no: string,
     *     va_strategy?: string
     * }  $vaInfo
     * @param  array<string, mixed>  $additionalInfo
     * @return array{
     *     success: bool,
     *     external_order_id?: string,
     *     external_trx_id?: string,
     *     expired_at?: string|null,
     *     customer_no?: string,
     *     partner_service_id?: string,
     *     va_strategy?: string,
     *     raw_response?: array<string, mixed>,
     *     request_payload?: array<string, mixed>,
     *     error?: string,
     *     status?: int
     * }
     */
    private function sendUpdateVARequest(
        Member $member,
        float $amount,
        string $existingTrxId,
        array $vaInfo,
        string $description,
        array $additionalInfo,
    ): array {
        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['success' => false, 'error' => 'Gagal mendapatkan access token BTN.'];
            }

            $timestamp = now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
            $expiredDate = $this->expiredDate();

            $requestBody = [
                'partnerServiceId' => $vaInfo['partner_service_id'],
                'customerNo' => $vaInfo['customer_no'],
                'virtualAccountNo' => $vaInfo['virtual_account_no'],
                'virtualAccountName' => strtoupper(mb_substr((string) $member->full_name, 0, 20)),
                'trxId' => $existingTrxId,
                'totalAmount' => [
                    'value' => Money::formatBtnAmount($amount),
                    'currency' => 'IDR',
                ],
                'virtualAccountTrxType' => 'F',
                'expiredDate' => $expiredDate,
                'additionalInfo' => array_merge([
                    'description' => $description,
                    'payment' => 'PEMBAYARAN',
                    'paymentCode' => '000',
                    'currentAccountNo' => '',
                ], $additionalInfo),
            ];

            $externalId = 'PGV'.strtoupper(substr(bin2hex(random_bytes(6)), 0, 12));
            $response = $this->sendSignedPost('/transfer-va/update-va', $requestBody, $accessToken, $externalId, $timestamp);
            $responseData = $response->json() ?? [];

            if ($this->isBtnSuccess($responseData) && isset($responseData['virtualAccountData'])) {
                $vaData = $responseData['virtualAccountData'];

                return [
                    'success' => true,
                    'external_order_id' => (string) ($vaData['virtualAccountNo'] ?? $vaInfo['virtual_account_no']),
                    'external_trx_id' => (string) $vaData['trxId'],
                    'expired_at' => $this->resolvedExpiredAt($vaData['expiredDate'] ?? null, $expiredDate),
                    'customer_no' => $vaInfo['customer_no'],
                    'partner_service_id' => $vaInfo['partner_service_id'],
                    'va_strategy' => $vaInfo['va_strategy'] ?? VirtualAccountNumberGenerator::STRATEGY_PRIMARY,
                    'raw_response' => $responseData,
                    'request_payload' => $requestBody,
                ];
            }

            return [
                'success' => false,
                'status' => $response->status(),
                'error' => $responseData['responseMessage'] ?? 'Gagal memperbarui Virtual Account BTN.',
                'raw_response' => $responseData,
                'request_payload' => $requestBody,
            ];
        } catch (\Throwable $e) {
            Log::error('BTN Update VA Exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'error' => 'Terjadi kesalahan sistem saat memperbarui Virtual Account.'];
        }
    }

    /**
     * @return array{success: bool, status?: string, data?: array<string, mixed>, response?: array<string, mixed>, error?: string, message?: string, trx_id?: string}
     */
    private function executeInquiryRequest(
        string $partnerServiceId,
        string $customerNo,
        string $virtualAccountNo,
        ?string $trxId = null,
    ): array {
        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['success' => false, 'error' => 'Gagal mendapatkan access token BTN.'];
            }

            $resolvedPartnerServiceId = trim($partnerServiceId) !== ''
                ? trim($partnerServiceId)
                : '9'.str_pad($this->institutionCode, 4, '0', STR_PAD_LEFT);
            $timestamp = now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
            $inquiryTrxId = $trxId ?: strtoupper(bin2hex(random_bytes(8)));
            $uniqueExternalId = 'INQ'.time().strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

            $requestBody = [
                'partnerServiceId' => $resolvedPartnerServiceId,
                'customerNo' => $customerNo,
                'virtualAccountNo' => $virtualAccountNo,
                'trxId' => $inquiryTrxId,
            ];

            $response = $this->sendSignedPost('/transfer-va/inquiry-va', $requestBody, $accessToken, $uniqueExternalId, $timestamp);
            $responseData = $response->json() ?? [];
            $responseCode = $responseData['responseCode'] ?? '';
            $vaData = $responseData['virtualAccountData'] ?? [];

            if ($this->isBtnSuccess($responseData)) {
                return [
                    'success' => true,
                    'status' => 'active',
                    'data' => $vaData,
                    'response' => $responseData,
                    'trx_id' => $vaData['trxId'] ?? $inquiryTrxId,
                ];
            }

            if ($responseCode === '4043014') {
                return [
                    'success' => true,
                    'status' => 'paid',
                    'data' => $vaData,
                    'response' => $responseData,
                    'message' => 'Virtual Account sudah dibayar',
                ];
            }

            if ($responseCode === '4043012') {
                return [
                    'success' => true,
                    'status' => 'not_found',
                    'data' => $vaData,
                    'response' => $responseData,
                    'message' => 'Virtual Account tidak ditemukan atau sudah expired',
                ];
            }

            return [
                'success' => false,
                'status' => 'failed',
                'error' => $responseData['responseMessage'] ?? 'Inquiry gagal',
                'response' => $responseData,
            ];
        } catch (\Throwable $e) {
            Log::error('BTN Inquiry VA Exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function getAccessToken(): ?string
    {
        $cacheKey = 'btn_access_token';
        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $timestamp = now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
            $stringToSign = $this->oauthId.'|'.$timestamp;
            $signature = $this->generateRSASignature($stringToSign);

            $response = Http::connectTimeout(5)->timeout(30)->withHeaders([
                'X-TIMESTAMP' => $timestamp,
                'X-CLIENT-KEY' => $this->oauthId,
                'X-SIGNATURE' => $signature,
                'Content-Type' => 'application/json',
            ])->post($this->baseUrl.'/access-token/b2b', [
                'grantType' => 'client_credentials',
                'additionalInfo' => (object) [],
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $accessToken = $data['accessToken'] ?? null;
                $expiresIn = (int) ($data['expiresIn'] ?? 900);

                if (is_string($accessToken) && $accessToken !== '') {
                    Cache::put($cacheKey, $accessToken, now()->addSeconds(max(60, $expiresIn - 300)));

                    return $accessToken;
                }
            }

            Log::error('BTN OAuth Failed', [
                'status' => $response->status(),
                'response' => $response->json(),
            ]);

            return null;
        } catch (\Throwable $e) {
            Log::error('BTN OAuth Error', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $requestBody
     */
    private function sendSignedPost(
        string $endpoint,
        array $requestBody,
        string $accessToken,
        string $externalId,
        string $timestamp,
    ) {
        $path = '/snap/v1'.(str_starts_with($endpoint, '/') ? $endpoint : '/'.$endpoint);
        $bodyJson = json_encode($requestBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $bodyHash = strtolower(hash('sha256', (string) $bodyJson));
        $stringToSign = 'POST:'.$path.':'.$accessToken.':'.$bodyHash.':'.$timestamp;
        $signature = $this->generateHMACSignature($stringToSign);

        return Http::connectTimeout(5)->timeout(30)->withHeaders([
            'Authorization' => 'Bearer '.$accessToken,
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $signature,
            'X-PARTNER-ID' => $this->apiKey,
            'X-EXTERNAL-ID' => $externalId,
            'Content-Type' => 'application/json',
            'CHANNEL-ID' => $this->channelId,
        ])->post($this->baseUrl.$endpoint, $requestBody);
    }

    private function generateRSASignature(string $data): string
    {
        $privateKey = file_get_contents($this->privateKeyPath);
        $key = openssl_pkey_get_private((string) $privateKey);

        if ($key === false) {
            throw new \RuntimeException('Private key BTN tidak valid.');
        }

        openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA256);

        return base64_encode($signature);
    }

    private function generateHMACSignature(string $data): string
    {
        return base64_encode(hash_hmac('sha512', $data, $this->apiSecret, true));
    }

    /**
     * @param  array<string, mixed>  $responseData
     */
    private function isBtnSuccess(array $responseData): bool
    {
        $responseCode = (string) ($responseData['responseCode'] ?? '');
        $responseMessage = (string) ($responseData['responseMessage'] ?? '');

        return str_starts_with($responseCode, '200')
            || stripos($responseMessage, 'processed successfully') !== false;
    }

    private function expiredDate(): string
    {
        if ($this->vaExpiryMinutes <= 0) {
            return '';
        }

        return now()->addMinutes($this->vaExpiryMinutes)
            ->setTimezone('Asia/Jakarta')
            ->format('Y-m-d\TH:i:sP');
    }

    private function resolvedExpiredAt(mixed $btnExpiredDate, string $requestedExpiredDate): ?string
    {
        if ($requestedExpiredDate === '') {
            return null;
        }

        $fromBtn = is_string($btnExpiredDate) ? trim($btnExpiredDate) : '';

        return $fromBtn !== '' ? $fromBtn : $requestedExpiredDate;
    }
}
