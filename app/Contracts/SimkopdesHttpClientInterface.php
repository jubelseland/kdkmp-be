<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesHttpClient;
use Illuminate\Container\Attributes\Bind;

#[Bind(SimkopdesHttpClient::class)]
interface SimkopdesHttpClientInterface
{
    /**
     * @param  array<string, scalar|null>  $query
     * @return array{status: int, json: array<string, mixed>}
     */
    public function get(string $endpoint, array $query = []): array;

    /**
     * @param  array<mixed>  $payload
     * @return array{status: int, json: array<string, mixed>}
     */
    public function send(string $httpMethod, string $endpoint, array $payload, SimkopdesCrypto $crypto): array;

    /**
     * @return array{status: int, json: array<string, mixed>}
     */
    public function submitInstitutionPartnershipVerification(
        string $nikop,
        string $partnershipCode,
        string $pdfPath,
        SimkopdesCrypto $crypto,
    ): array;
}
