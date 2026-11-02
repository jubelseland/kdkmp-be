<?php

namespace App\Jobs;

use App\Contracts\SimkopdesHttpClientInterface;
use App\Models\Cooperative;
use App\Models\SimkopdesOutbox;
use App\Services\Simkopdes\SimkopdesCooperativeSyncService;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesResponseDecoder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessSimkopdesOutbox implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var array<int>
     */
    public array $backoff = [60, 300, 900, 1800, 3600];

    /**
     * Create a new job instance.
     */
    public function __construct(
        public readonly int $outboxId,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(
        SimkopdesHttpClientInterface $client,
        SimkopdesResponseDecoder $decoder,
        SimkopdesCooperativeSyncService $cooperativeSync,
    ): void {
        $outbox = SimkopdesOutbox::query()->find($this->outboxId);
        if (! $outbox) {
            return;
        }

        if ($outbox->status === 'sent') {
            return;
        }

        $crypto = SimkopdesCrypto::fromConfig();

        DB::transaction(function () use ($outbox): void {
            $outbox->update([
                'status' => 'processing',
                'attempts' => (int) $outbox->attempts + 1,
                'last_error' => null,
            ]);
        });

        try {
            $payload = is_array($outbox->payload_json) ? $outbox->payload_json : [];

            $result = $client->send(
                (string) ($outbox->http_method ?: 'POST'),
                $outbox->endpoint,
                $payload,
                $crypto,
            );

            /** @var array<string, mixed> $responseJson */
            $responseJson = (array) ($result['json'] ?? []);
            $decodedData = $decoder->decodeDataField($responseJson, $crypto);

            if ($decodedData !== null && $this->isCooperativeSyncEndpoint($outbox->endpoint)) {
                $cooperative = $this->resolveCooperative($outbox);
                if ($cooperative) {
                    $cooperativeSync->apply($cooperative, $decodedData);
                }
            }

            $storedResponse = $responseJson;
            if ($decodedData !== null) {
                $storedResponse['data'] = $decodedData;
            }

            $outbox->update([
                'status' => 'sent',
                'last_response_json' => $storedResponse,
                'last_response_status' => (int) ($result['status'] ?? 200),
                'payload_encrypted' => null,
                'next_attempt_at' => null,
            ]);
        } catch (Throwable $e) {
            $attempts = (int) $outbox->attempts;
            $exhausted = $attempts >= SimkopdesOutbox::maxAttempts();

            $outbox->update([
                'status' => $exhausted ? 'failed' : 'pending',
                'last_error' => mb_substr($e->getMessage(), 0, 5000),
                'next_attempt_at' => $exhausted ? null : now()->addSeconds($this->retryDelaySeconds($attempts)),
            ]);

            return;
        }
    }

    public function failed(Throwable $exception): void
    {
        SimkopdesOutbox::query()
            ->whereKey($this->outboxId)
            ->update([
                'status' => 'failed',
                'last_error' => mb_substr($exception->getMessage(), 0, 5000),
            ]);
    }

    /**
     * Jeda sebelum percobaan berikutnya, membesar mengikuti $backoff (maksimum = elemen terakhir).
     */
    private function retryDelaySeconds(int $attempts): int
    {
        $index = min(max($attempts, 1), count($this->backoff)) - 1;

        return $this->backoff[$index];
    }

    private function isCooperativeSyncEndpoint(string $endpoint): bool
    {
        return str_contains($endpoint, 'sync-cooperative');
    }

    private function resolveCooperative(SimkopdesOutbox $outbox): ?Cooperative
    {
        if ($outbox->related_type === (new Cooperative)->getMorphClass() && $outbox->related_id) {
            return Cooperative::query()->find($outbox->related_id);
        }

        return null;
    }
}
