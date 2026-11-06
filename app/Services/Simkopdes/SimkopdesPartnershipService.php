<?php

namespace App\Services\Simkopdes;

use App\Contracts\SimkopdesHttpClientInterface;
use App\Models\Cooperative;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class SimkopdesPartnershipService
{
    public function __construct(
        private readonly SimkopdesHttpClientInterface $httpClient,
        private readonly SimkopdesHttpExceptionMapper $exceptionMapper,
        private readonly SimkopdesOutboxService $outboxService,
    ) {}

    /**
     * @return array{status: int, json: array<string, mixed>}
     */
    public function submit(Cooperative $cooperative, string $partnershipCode, string $pdfAbsolutePath): array
    {
        if (! (bool) config('simkopdes.enabled')) {
            throw new RuntimeException('Integrasi SIMKOPDES nonaktif (SIMKOPDES_ENABLED=false).');
        }

        $nikop = trim((string) $cooperative->nik);
        if ($nikop === '') {
            throw new RuntimeException('NIKOP koperasi belum diisi.');
        }

        $partnershipCode = trim($partnershipCode);
        if ($partnershipCode === '') {
            throw new RuntimeException('Kode partnership wajib diisi.');
        }

        if (! is_file($pdfAbsolutePath)) {
            throw new RuntimeException('File PDF dokumen kerjasama tidak ditemukan.');
        }

        $size = filesize($pdfAbsolutePath);
        if ($size === false || $size > 25 * 1024 * 1024) {
            throw new RuntimeException('PDF terlalu besar (maksimal 25 MB).');
        }

        $crypto = SimkopdesCrypto::fromConfig();

        try {
            $result = $this->httpClient->submitInstitutionPartnershipVerification(
                $nikop,
                $partnershipCode,
                $pdfAbsolutePath,
                $crypto,
            );
        } catch (Throwable $exception) {
            $message = $this->exceptionMapper->userMessage(
                $exception,
                'Verifikasi partnership gagal',
            );
            $httpStatus = $exception instanceof RequestException
                ? $exception->response->status()
                : null;

            Log::warning('Simkopdes partnership verification failed', [
                'cooperative_id' => $cooperative->getKey(),
                'nikop' => $nikop,
                'http_status' => $httpStatus,
                'reason' => $message,
            ]);

            $this->outboxService->recordPartnershipAttempt($cooperative, false, $httpStatus, $message);

            throw new RuntimeException($message, 0, $exception);
        }

        $cooperative->forceFill([
            'simkopdes_partnership_verified_at' => now(),
        ])->save();

        $this->outboxService->recordPartnershipAttempt(
            $cooperative,
            true,
            (int) $result['status'],
            null,
            $result['json'],
        );

        return $result;
    }
}
