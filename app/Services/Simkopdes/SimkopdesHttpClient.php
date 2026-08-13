<?php

namespace App\Services\Simkopdes;

use App\Contracts\SimkopdesHttpClientInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class SimkopdesHttpClient implements SimkopdesHttpClientInterface
{
    public function __construct(
        private readonly SimkopdesTokenManager $tokenManager,
    ) {}

    public function request(): PendingRequest
    {
        return $this->baseRequest()->asJson();
    }

    /**
     * Request untuk multipart (partnership). Tanpa asJson() agar field form terkirim.
     */
    private function multipartRequest(): PendingRequest
    {
        return $this->baseRequest();
    }

    private function baseRequest(): PendingRequest
    {
        $baseUrl = (string) config('simkopdes.base_url');
        $timeout = (int) config('simkopdes.http.timeout_seconds');
        $connectTimeout = (int) config('simkopdes.http.connect_timeout_seconds');
        $retryDelays = (array) config('simkopdes.http.retry_delays_ms', [200, 500, 1000]);

        return Http::baseUrl($baseUrl)
            ->timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->acceptJson()
            ->withToken($this->tokenManager->getToken())
            ->retry(
                $retryDelays,
                0,
                function (Throwable $exception, PendingRequest $request): bool {
                    if (! $exception instanceof RequestException) {
                        return false;
                    }

                    if ($exception->response->status() !== 401) {
                        return false;
                    }

                    $request->withToken($this->tokenManager->refreshToken());

                    return true;
                },
            );
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array{status: int, json: array<string, mixed>}
     */
    public function get(string $endpoint, array $query = []): array
    {
        if (! (bool) config('simkopdes.enabled')) {
            throw new RuntimeException('Simkopdes integration is disabled (SIMKOPDES_ENABLED=false).');
        }

        $response = $this->request()->get($endpoint, $query);
        $response->throw();

        return [
            'status' => $response->status(),
            'json' => (array) $response->json(),
        ];
    }

    /**
     * @param  array<mixed>  $payload
     */
    public function send(string $httpMethod, string $endpoint, array $payload, SimkopdesCrypto $crypto): array
    {
        if (! (bool) config('simkopdes.enabled')) {
            throw new RuntimeException('Simkopdes integration is disabled (SIMKOPDES_ENABLED=false).');
        }

        $method = strtoupper(trim($httpMethod));

        if ($method === 'GET') {
            $response = $this->request()->get($endpoint);
        } else {
            $encrypted = $crypto->encryptJson($payload);
            $response = $this->request()->send($method, $endpoint, [
                'json' => [
                    'data' => $encrypted,
                ],
            ]);
        }

        $response->throw();

        return [
            'status' => $response->status(),
            'json' => (array) $response->json(),
        ];
    }

    public function submitInstitutionPartnershipVerification(
        string $nikop,
        string $partnershipCode,
        string $pdfPath,
        SimkopdesCrypto $crypto
    ): array {
        if (! (bool) config('simkopdes.enabled')) {
            throw new RuntimeException('Simkopdes integration is disabled (SIMKOPDES_ENABLED=false).');
        }

        if ($nikop === '' || $partnershipCode === '') {
            throw new RuntimeException('nikop / partnership_code is required.');
        }

        $endpoint = (string) config('simkopdes.endpoints.institution_partnership_verification');
        if ($endpoint === '') {
            throw new RuntimeException('Simkopdes endpoint institution_partnership_verification is not configured.');
        }

        // Jangan pakai request() yang memanggil asJson() — field multipart tidak terkirim ke API.
        $response = $this->multipartRequest()
            ->attach(
                'dokumen_kerjasama',
                file_get_contents($pdfPath),
                basename($pdfPath),
                ['Content-Type' => 'application/pdf'],
            )
            ->post($endpoint, [
                'nikop' => $crypto->encryptString($nikop),
                'partnership_code' => $crypto->encryptString($partnershipCode),
            ]);

        $response->throw();

        return [
            'status' => $response->status(),
            'json' => (array) $response->json(),
        ];
    }
}
