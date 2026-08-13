<?php

declare(strict_types=1);

namespace App\Services\Idempotency;

use App\Exceptions\IdempotencyException;
use App\Models\IdempotencyRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

class IdempotencyService
{
    /**
     * Masa retensi record idempotency (dipakai juga sebagai batas reclaim status processing).
     */
    private const RETENTION_DAYS = 7;

    /**
     * Klaim slot idempotency secara atomik.
     *
     * Mengembalikan record berstatus `processing` (klaim baru / reclaim) atau
     * `completed` (caller harus melakukan replay response tersimpan).
     *
     * @throws IdempotencyException konflik hash (409) atau permintaan masih diproses (409)
     */
    public function begin(
        string $actorType,
        ?int $actorId,
        string $operation,
        string $idempotencyKey,
        string $requestHash,
    ): IdempotencyRequest {
        try {
            return IdempotencyRequest::create([
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'operation' => $operation,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'status' => IdempotencyRequest::STATUS_PROCESSING,
                'expires_at' => now()->addDays(self::RETENTION_DAYS),
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->resolveExisting($actorType, $actorId, $operation, $idempotencyKey, $requestHash);
        }
    }

    /**
     * Tandai permintaan selesai dan simpan response untuk replay.
     *
     * @param  array<string, mixed>  $responseBody
     */
    public function complete(
        IdempotencyRequest $record,
        int $responseStatus,
        array $responseBody,
        ?Model $resource = null,
    ): void {
        $record->update([
            'status' => IdempotencyRequest::STATUS_COMPLETED,
            'response_status' => $responseStatus,
            'response_body' => $responseBody,
            'resource_type' => $resource?->getMorphClass(),
            'resource_id' => $resource?->getKey(),
        ]);
    }

    /**
     * Tandai gagal transient sehingga klien boleh retry dengan key yang sama.
     */
    public function fail(IdempotencyRequest $record): void
    {
        $record->update([
            'status' => IdempotencyRequest::STATUS_FAILED,
            'response_status' => null,
            'response_body' => null,
        ]);
    }

    /**
     * Hash request kanonik: method + path + body JSON (key terurut) + user id.
     *
     * @param  array<string, mixed>  $payload
     */
    public function hashRequest(Request $request, array $payload, ?int $actorId): string
    {
        $canonical = $this->canonicalize($payload);

        return hash('sha256', implode('|', [
            strtoupper($request->method()),
            '/'.ltrim($request->path(), '/'),
            json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            (string) ($actorId ?? 'guest'),
        ]));
    }

    /**
     * Record duplikat ditemukan: replay, conflict, in-progress, atau reclaim.
     */
    private function resolveExisting(
        string $actorType,
        ?int $actorId,
        string $operation,
        string $idempotencyKey,
        string $requestHash,
    ): IdempotencyRequest {
        $existing = IdempotencyRequest::query()
            ->where('actor_type', $actorType)
            ->where('actor_id', $actorId)
            ->where('operation', $operation)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing === null) {
            throw IdempotencyException::inProgress();
        }

        if ($existing->request_hash !== $requestHash) {
            throw IdempotencyException::keyConflict();
        }

        if ($existing->isCompleted()) {
            return $existing;
        }

        if ($existing->isProcessing() && ! $existing->isExpired()) {
            throw IdempotencyException::inProgress();
        }

        return $this->reclaim($existing);
    }

    /**
     * Klaim ulang record failed / processing kedaluwarsa secara atomik (guard race).
     */
    private function reclaim(IdempotencyRequest $existing): IdempotencyRequest
    {
        $claimed = IdempotencyRequest::query()
            ->whereKey($existing->getKey())
            ->where(function ($query) {
                $query->where('status', IdempotencyRequest::STATUS_FAILED)
                    ->orWhere(function ($inner) {
                        $inner->where('status', IdempotencyRequest::STATUS_PROCESSING)
                            ->where('expires_at', '<', now());
                    });
            })
            ->update([
                'status' => IdempotencyRequest::STATUS_PROCESSING,
                'response_status' => null,
                'response_body' => null,
                'expires_at' => now()->addDays(self::RETENTION_DAYS),
            ]);

        if ($claimed === 0) {
            throw IdempotencyException::inProgress();
        }

        return $existing->refresh();
    }

    /**
     * Urutkan key array secara rekursif agar hash stabil terhadap urutan field.
     */
    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $isAssoc = array_keys($value) !== range(0, count($value) - 1);

        $result = array_map(fn ($item) => $this->canonicalize($item), $value);

        if ($isAssoc) {
            ksort($result);
        }

        return $result;
    }
}
