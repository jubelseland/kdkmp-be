<?php

namespace App\Services\PaymentGateway\Providers\Btn;

use App\Contracts\PaymentGatewayProvider;
use App\Helpers\Money;
use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\BtnExternalId;
use App\Support\VirtualAccountNumberGenerator;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class BtnVaProvider implements PaymentGatewayProvider
{
    /**
     * Batas panjang field request create/update VA (spesifikasi BTN SNAP VA v2.04, B.2.1).
     */
    private const MAX_VIRTUAL_ACCOUNT_NAME = 30;

    private const MAX_DESCRIPTION = 60;

    private const MAX_PAYMENT = 40;

    private const MAX_PAYMENT_CODE = 11;

    private const MAX_CURRENT_ACCOUNT_NO = 16;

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
        $this->institutionCode = (string) config('services.btn.institution_code', '6663');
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
        Member|User $member,
        Model $payable,
        string $amount,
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

        $vaInfo = $metadata['va_allocation'] ?? null;

        if (! is_array($vaInfo)) {
            return [
                'success' => false,
                'error' => 'Alokasi Virtual Account belum tersedia.',
            ];
        }
        $trxPrefix = (string) ($metadata['trx_prefix'] ?? 'KDP'.$payable->getKey());
        $paymentLabel = (string) ($metadata['payment'] ?? 'PEMBAYARAN');
        $paymentCode = (string) ($metadata['payment_code'] ?? '000');
        if (! $this->isValidCurrentAccountNo($currentAccountNo)) {
            return [
                'success' => false,
                'error' => 'Rekening settlement BTN harus berupa angka maksimal '.self::MAX_CURRENT_ACCOUNT_NO.' digit.',
            ];
        }

        $reference = (string) (data_get($metadata, 'additional_info.reference_number')
            ?? data_get($metadata, 'additional_info.order_number')
            ?? '');
        $additionalInfo = $this->buildAdditionalInfo(
            description: $this->describeWithReference($description, $reference),
            payment: $paymentLabel,
            paymentCode: $paymentCode,
            currentAccountNo: $currentAccountNo,
        );

        $trxId = (string) ($metadata['trx_id'] ?? ($trxPrefix.time().substr((string) $payable->getKey(), -4)));
        $externalId = (string) ($metadata['external_id'] ?? BtnExternalId::generate(BtnExternalId::PREFIX_CREATE));

        return $this->sendCreateVARequest(
            member: $member,
            amount: $amount,
            trxId: $trxId,
            externalId: $externalId,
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
     * Laporan pembayaran VA dari BTN (B.2.5 Report VA) untuk rentang tanggal (yyyy-MM-dd, WIB).
     *
     * @return array{
     *     success: bool,
     *     rows?: list<array{virtual_account_no: string, customer_no: string, name: string, paid_at: ?CarbonInterface, total_amount: string, paid_amount: string, raw: array<string, mixed>}>,
     *     reference_no?: string|null,
     *     response?: array<string, mixed>,
     *     error?: string
     * }
     */
    public function report(string $startDate, string $endDate): array
    {
        try {
            $accessToken = $this->getAccessToken();

            if (! $accessToken) {
                return ['success' => false, 'error' => 'Gagal mendapatkan access token BTN.'];
            }

            $requestBody = [
                'partnerServiceId' => '9'.str_pad($this->institutionCode, 4, '0', STR_PAD_LEFT),
                'startDate' => $startDate,
                'endDate' => $endDate,
            ];
            $timestamp = now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
            $response = $this->sendSignedPost(
                '/transfer-va/report',
                $requestBody,
                $accessToken,
                BtnExternalId::generate(BtnExternalId::PREFIX_REPORT),
                $timestamp,
            );
            $responseData = $response->json() ?? [];

            if (! $this->isBtnSuccess($responseData)) {
                return [
                    'success' => false,
                    'error' => $responseData['responseMessage'] ?? 'Gagal mengambil laporan VA BTN.',
                    'response' => $responseData,
                ];
            }

            $rows = array_map(fn (array $row): array => [
                'virtual_account_no' => trim((string) ($row['virtualAccountNo'] ?? '')),
                'customer_no' => trim((string) ($row['customerNo'] ?? '')),
                'name' => (string) ($row['virtualAccountName'] ?? ''),
                'paid_at' => $this->parseBtnDateTime($row['trxDateTime'] ?? null),
                'total_amount' => (string) data_get($row, 'totalAmount.value', ''),
                'paid_amount' => (string) ($row['paidBills'] ?? data_get($row, 'paidAmount.value', '')),
                'raw' => $row,
            ], array_values(array_filter((array) ($responseData['virtualAccountData'] ?? []), 'is_array')));

            return [
                'success' => true,
                'rows' => $rows,
                'reference_no' => data_get($responseData, 'additionalInfo.referenceNo'),
                'response' => $responseData,
            ];
        } catch (Throwable $e) {
            Log::error('BTN Report VA Exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'error' => 'Terjadi kesalahan sistem saat mengambil laporan VA BTN.'];
        }
    }

    /**
     * Update nominal and/or expiry for an existing pending BTN VA.
     *
     * @return array<string, mixed>
     */
    public function update(
        PaymentGatewaySession $session,
        string $amount,
        ?CarbonInterface $expiresAt = null,
        string $externalId = '',
    ): array {
        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                return ['success' => false, 'error' => 'Gagal mendapatkan access token BTN.'];
            }

            $session->loadMissing(['member', 'user', 'paymentMethod']);
            $currentAccountNo = (string) data_get(
                $session->paymentMethod?->account_details,
                'settlement_account_number',
                '',
            );

            if ($currentAccountNo === '') {
                return ['success' => false, 'error' => 'Rekening settlement BTN belum dikonfigurasi.'];
            }

            if (! $this->isValidCurrentAccountNo($currentAccountNo)) {
                return ['success' => false, 'error' => 'Rekening settlement BTN harus berupa angka maksimal '.self::MAX_CURRENT_ACCOUNT_NO.' digit.'];
            }

            $expiredDate = $expiresAt?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP')
                ?? $this->expiredDate();
            $timestamp = now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
            $requestBody = [
                'partnerServiceId' => (string) $session->partner_service_id,
                'customerNo' => (string) $session->customer_no,
                'virtualAccountNo' => (string) $session->external_order_id,
                'virtualAccountName' => $this->virtualAccountName($session->member?->full_name ?? $session->user?->name),
                'trxId' => (string) $session->external_trx_id,
                'totalAmount' => [
                    'value' => Money::formatBtnAmount($amount),
                    'currency' => 'IDR',
                ],
                'virtualAccountTrxType' => 'F',
                'expiredDate' => $expiredDate,
                'additionalInfo' => $this->buildAdditionalInfo(
                    description: (string) data_get($session->request_payload, 'additionalInfo.description', ''),
                    payment: (string) data_get($session->request_payload, 'additionalInfo.payment', 'PEMBAYARAN'),
                    paymentCode: (string) data_get($session->request_payload, 'additionalInfo.paymentCode', '000'),
                    currentAccountNo: $currentAccountNo,
                ),
            ];
            if (! BtnExternalId::isValid($externalId)) {
                return ['success' => false, 'error' => 'External ID update BTN tidak valid.'];
            }
            $response = $this->sendSignedPost(
                '/transfer-va/update-va',
                $requestBody,
                $accessToken,
                $externalId,
                $timestamp,
            );
            $responseData = $response->json() ?? [];

            if ($this->isBtnSuccess($responseData) && isset($responseData['virtualAccountData'])) {
                $vaData = $responseData['virtualAccountData'];
                $responseVa = (string) ($vaData['virtualAccountNo'] ?? $session->external_order_id);
                $responseTrxId = (string) ($vaData['trxId'] ?? $session->external_trx_id);

                if ($responseVa !== (string) $session->external_order_id
                    || $responseTrxId !== (string) $session->external_trx_id) {
                    return [
                        'success' => false,
                        'error' => 'Identitas Virtual Account pada respons update BTN tidak sesuai.',
                        'raw_response' => $responseData,
                        'request_payload' => $requestBody,
                    ];
                }

                return [
                    'success' => true,
                    'external_order_id' => $responseVa,
                    'external_trx_id' => $responseTrxId,
                    'expired_at' => $this->resolvedExpiredAt($vaData['expiredDate'] ?? null, $expiredDate),
                    'raw_response' => $responseData,
                    'request_payload' => $requestBody,
                    'external_id' => $externalId,
                ];
            }

            return [
                'success' => false,
                'status' => $response->status(),
                'error' => $responseData['responseMessage'] ?? 'Gagal memperbarui Virtual Account BTN.',
                'raw_response' => $responseData,
                'request_payload' => $requestBody,
                'external_id' => $externalId,
            ];
        } catch (Throwable $e) {
            Log::error('BTN Update VA Exception', [
                'session_id' => $session->id,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => 'Terjadi kesalahan sistem saat memperbarui Virtual Account.'];
        }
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
        Member|User $member,
        string $amount,
        string $trxId,
        string $externalId,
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
                'virtualAccountName' => $this->virtualAccountName($member instanceof Member ? $member->full_name : $member->name),
                'trxId' => $trxId,
                'totalAmount' => [
                    'value' => Money::formatBtnAmount($amount),
                    'currency' => 'IDR',
                ],
                'virtualAccountTrxType' => 'F',
                'expiredDate' => $expiredDate,
                'additionalInfo' => $additionalInfo,
            ];

            $response = $this->sendSignedPost('/transfer-va/create-va', $requestBody, $accessToken, $externalId, $timestamp);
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
        } catch (Throwable $e) {
            Log::error('BTN Create VA Exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'error' => 'Terjadi kesalahan sistem saat membuat Virtual Account.'];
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
            $uniqueExternalId = BtnExternalId::generate(BtnExternalId::PREFIX_INQUIRY);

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
                $isPaid = trim((string) ($vaData['paymentDate'] ?? '')) !== '';

                return [
                    'success' => true,
                    'status' => $isPaid ? 'paid' : 'active',
                    'data' => $vaData,
                    'response' => $responseData,
                    'trx_id' => $vaData['trxId'] ?? $inquiryTrxId,
                ];
            }

            if (str_starts_with($responseCode, '404') && str_ends_with($responseCode, '14')) {
                return [
                    'success' => true,
                    'status' => 'paid',
                    'data' => $vaData,
                    'response' => $responseData,
                    'message' => 'Virtual Account sudah dibayar',
                ];
            }

            if (str_starts_with($responseCode, '404') && (str_ends_with($responseCode, '12') || str_ends_with($responseCode, '19'))) {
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
        } catch (Throwable $e) {
            Log::error('BTN Inquiry VA Exception', ['error' => $e->getMessage()]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Request a new B2B access token from BTN, bypassing the cache (used to check connectivity & credentials).
     */
    public function requestFreshAccessToken(): ?string
    {
        return $this->getAccessToken(forceRefresh: true);
    }

    private function getAccessToken(bool $forceRefresh = false): ?string
    {
        $cacheKey = $this->tokenCacheKey();

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            return Cache::lock($cacheKey.':lock', 10)->block(5, function () use ($cacheKey): ?string {
                $cachedInsideLock = Cache::get($cacheKey);
                if (is_string($cachedInsideLock) && $cachedInsideLock !== '') {
                    return $cachedInsideLock;
                }

                $timestamp = now()->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
                $stringToSign = $this->oauthId.'|'.$timestamp;
                $signature = $this->generateRSASignature($stringToSign);

                $response = $this->httpRequest()->withHeaders([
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
                ]);

                return null;
            });
        } catch (Throwable $e) {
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
    ): Response {
        $path = '/snap/v1'.(str_starts_with($endpoint, '/') ? $endpoint : '/'.$endpoint);
        $bodyJson = json_encode($requestBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $bodyHash = strtolower(hash('sha256', (string) $bodyJson));
        $stringToSign = 'POST:'.$path.':'.$accessToken.':'.$bodyHash.':'.$timestamp;
        $signature = $this->generateHMACSignature($stringToSign);

        $externalIdPrefix = preg_match('/^[A-Z]/', $externalId) === 1
            ? $externalId[0]
            : BtnExternalId::PREFIX_CREATE;

        $response = $this->httpRequest($externalIdPrefix)->withHeaders([
            'Authorization' => 'Bearer '.$accessToken,
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $signature,
            'X-PARTNER-ID' => $this->apiKey,
            'X-EXTERNAL-ID' => $externalId,
            'Content-Type' => 'application/json',
            'CHANNEL-ID' => $this->channelId,
        ])->post($this->baseUrl.$endpoint, $requestBody);

        if ($response->status() !== 401) {
            return $response;
        }

        $refreshedToken = $this->getAccessToken(forceRefresh: true);
        if (! is_string($refreshedToken) || $refreshedToken === '') {
            return $response;
        }

        $refreshedStringToSign = 'POST:'.$path.':'.$refreshedToken.':'.$bodyHash.':'.$timestamp;

        return $this->httpRequest($externalIdPrefix)->withHeaders([
            'Authorization' => 'Bearer '.$refreshedToken,
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $this->generateHMACSignature($refreshedStringToSign),
            'X-PARTNER-ID' => $this->apiKey,
            'X-EXTERNAL-ID' => BtnExternalId::generate($externalIdPrefix),
            'Content-Type' => 'application/json',
            'CHANNEL-ID' => $this->channelId,
        ])->post($this->baseUrl.$endpoint, $requestBody);
    }

    /**
     * @param  string|null  $externalIdPrefix  When set, every retry gets a fresh X-EXTERNAL-ID (BTN rejects reuse within a day).
     */
    private function httpRequest(?string $externalIdPrefix = null): PendingRequest
    {
        $retryDelays = (array) config('services.btn.retry_delays_ms', [200, 500]);

        return Http::connectTimeout((int) config('services.btn.connect_timeout_seconds', 5))
            ->timeout((int) config('services.btn.timeout_seconds', 30))
            ->retry(
                $retryDelays,
                0,
                static function (Throwable $exception, PendingRequest $request) use ($externalIdPrefix): bool {
                    $shouldRetry = $exception instanceof ConnectionException
                        || ($exception instanceof RequestException
                            && ($exception->response->status() === 429 || $exception->response->serverError()));

                    if ($shouldRetry && $externalIdPrefix !== null) {
                        $request->replaceHeaders(['X-EXTERNAL-ID' => BtnExternalId::generate($externalIdPrefix)]);
                    }

                    return $shouldRetry;
                },
                throw: false,
            );
    }

    private function tokenCacheKey(): string
    {
        return 'btn_access_token:'.hash('sha256', $this->baseUrl.'|'.$this->oauthId);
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
    /**
     * additionalInfo hanya berisi field yang didefinisikan spesifikasi BTN, dipotong sesuai batas panjangnya.
     *
     * @return array{description: string, payment: string, paymentCode: string, currentAccountNo: string}
     */
    private function buildAdditionalInfo(string $description, string $payment, string $paymentCode, string $currentAccountNo): array
    {
        return [
            'description' => $this->limitText($description, self::MAX_DESCRIPTION),
            'payment' => $this->limitText($payment, self::MAX_PAYMENT),
            'paymentCode' => $this->limitText($paymentCode, self::MAX_PAYMENT_CODE),
            'currentAccountNo' => $currentAccountNo,
        ];
    }

    private function describeWithReference(string $description, string $reference): string
    {
        $description = trim($description);

        if ($reference === '' || str_contains($description, $reference)) {
            return $description;
        }

        return trim($reference.' '.$description);
    }

    private function virtualAccountName(?string $fullName): string
    {
        $name = $this->limitText(mb_strtoupper((string) $fullName), self::MAX_VIRTUAL_ACCOUNT_NAME);

        return $name !== '' ? $name : 'ANGGOTA KOPERASI';
    }

    /**
     * trxDateTime BTN bisa berformat ISO 8601 basic (20180206T170135Z) atau extended.
     */
    private function parseBtnDateTime(mixed $value): ?CarbonInterface
    {
        $value = is_string($value) ? trim($value) : '';

        if ($value === '') {
            return null;
        }

        try {
            $parsed = preg_match('/^\d{8}T\d{6}Z$/', $value) === 1
                ? Carbon::createFromFormat('Ymd\THis\Z', $value, 'UTC')
                : Carbon::parse($value);

            return $parsed->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }

    private function limitText(string $value, int $maxLength): string
    {
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $value));

        return rtrim(mb_substr($normalized, 0, $maxLength));
    }

    private function isValidCurrentAccountNo(string $currentAccountNo): bool
    {
        return preg_match('/^\d{1,'.self::MAX_CURRENT_ACCOUNT_NO.'}$/', $currentAccountNo) === 1;
    }

    private function isBtnSuccess(array $responseData): bool
    {
        $responseCode = (string) ($responseData['responseCode'] ?? '');

        return str_starts_with($responseCode, '200');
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
