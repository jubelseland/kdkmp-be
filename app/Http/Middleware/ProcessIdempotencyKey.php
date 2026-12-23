<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyException;
use App\Models\IdempotencyRequest;
use App\Services\Idempotency\IdempotencyService;
use App\Support\ApiResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Ledger idempotency untuk mutasi finansial.
 *
 * Mode `optional`: proses key hanya jika header Idempotency-Key dikirim.
 * Mode `required`: tolak 422 jika header tidak ada (untuk /api/v1 nanti).
 */
class ProcessIdempotencyKey
{
    private const HEADER = 'Idempotency-Key';

    private const MAX_KEY_LENGTH = 100;

    public function __construct(private readonly IdempotencyService $idempotency) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $mode = 'optional', ?string $operation = null): Response
    {
        $key = trim((string) $request->header(self::HEADER, ''));

        if ($key === '') {
            if ($mode === 'required') {
                return ApiResponder::failure(
                    'Header Idempotency-Key wajib dikirim untuk operasi ini.',
                    422,
                    ['idempotency_key' => ['Header Idempotency-Key wajib diisi.']],
                    'idempotency_key_required',
                );
            }

            return $next($request);
        }

        if (mb_strlen($key) > self::MAX_KEY_LENGTH) {
            return ApiResponder::validationFailed(
                ['idempotency_key' => ['Header Idempotency-Key maksimal '.self::MAX_KEY_LENGTH.' karakter.']],
            );
        }

        $user = $request->user();
        $actorType = $user !== null ? $user->getMorphClass() : 'guest';
        $actorId = $user?->getKey();
        $operation = $operation ?? $this->resolveOperation($request);
        $requestHash = $this->idempotency->hashRequest($request, $this->hashablePayload($request), $actorId);

        try {
            $record = $this->idempotency->begin($actorType, $actorId, $operation, $key, $requestHash);
        } catch (IdempotencyException $e) {
            return ApiResponder::failure($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        }

        if ($record->isCompleted()) {
            return $this->replay($record);
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $this->idempotency->fail($record);

            throw $e;
        }

        $this->recordOutcome($record, $response);

        return $response;
    }

    private function replay(IdempotencyRequest $record): Response
    {
        return response()
            ->json($record->response_body, $record->response_status ?? 200)
            ->header('Idempotency-Replayed', 'true');
    }

    private function recordOutcome(IdempotencyRequest $record, Response $response): void
    {
        $status = $response->getStatusCode();

        if ($status >= 500) {
            $this->idempotency->fail($record);

            return;
        }

        $body = json_decode((string) $response->getContent(), true);

        if (! is_array($body)) {
            // Response non-JSON tidak bisa direplay; lepaskan klaim agar retry berjalan normal.
            $this->idempotency->fail($record);

            return;
        }

        $this->idempotency->complete($record, $status, $body);
    }

    /**
     * Fallback nama operasi bila parameter middleware tidak diberikan.
     */
    private function resolveOperation(Request $request): string
    {
        $routeName = $request->route()?->getName();

        if (is_string($routeName) && $routeName !== '') {
            return $routeName;
        }

        return strtolower($request->method()).':'.$request->path();
    }

    /**
     * Payload untuk hashing: seluruh input kecuali file upload (tidak deterministik) dan PIN. Hash tanpa kunci atas
     * PIN 6 angka bisa ditebak habis bila tabel idempotensi bocor, dan PIN tidak menentukan hasil permintaan.
     *
     * @return array<string, mixed>
     */
    private function hashablePayload(Request $request): array
    {
        return $request->except([...array_keys($request->allFiles()), 'payment_pin']);
    }
}
