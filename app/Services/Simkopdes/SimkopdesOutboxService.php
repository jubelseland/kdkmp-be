<?php

namespace App\Services\Simkopdes;

use App\Jobs\ProcessSimkopdesOutbox;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingTransaction;
use App\Models\SimkopdesOutbox;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class SimkopdesOutboxService
{
    public function __construct(
        private readonly SimkopdesMemberPayloadMapper $memberPayloadMapper,
        private readonly SimkopdesSavingPayloadMapper $savingPayloadMapper,
        private readonly SimkopdesProductTransactionPayloadMapper $productTransactionPayloadMapper,
        private readonly SimkopdesFinancialReportPayloadMapper $financialReportPayloadMapper,
    ) {}

    /**
     * @param  array<mixed>  $payload
     */
    public function enqueue(string $endpoint, array $payload, ?Model $related = null, string $httpMethod = 'POST'): SimkopdesOutbox
    {
        $outbox = SimkopdesOutbox::query()->create([
            'endpoint' => $endpoint,
            'http_method' => strtoupper(trim($httpMethod)) ?: 'POST',
            'payload_json' => $payload,
            'status' => 'pending',
            'next_attempt_at' => now(),
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
        ]);

        ProcessSimkopdesOutbox::dispatch($outbox->id);

        return $outbox;
    }

    /**
     * Catat percobaan verifikasi partnership sebagai riwayat (tidak diproses worker).
     *
     * Kode partnership dan PDF sengaja tidak disimpan.
     *
     * @param  array<string, mixed>|null  $responseJson
     */
    public function recordPartnershipAttempt(
        Cooperative $cooperative,
        bool $succeeded,
        ?int $httpStatus,
        ?string $error = null,
        ?array $responseJson = null,
    ): SimkopdesOutbox {
        return SimkopdesOutbox::query()->create([
            'endpoint' => (string) config('simkopdes.endpoints.institution_partnership_verification'),
            'http_method' => 'POST',
            'payload_json' => ['nikop' => (string) $cooperative->nik],
            'status' => $succeeded ? 'sent' : 'failed',
            'attempts' => 1,
            'last_error' => $error !== null ? mb_substr($error, 0, 5000) : null,
            'last_response_json' => $responseJson,
            'last_response_status' => $httpStatus,
            'related_type' => $cooperative->getMorphClass(),
            'related_id' => $cooperative->getKey(),
        ]);
    }

    public function retry(SimkopdesOutbox $outbox): SimkopdesOutbox
    {
        $outbox->update([
            'status' => 'pending',
            'attempts' => 0,
            'next_attempt_at' => now(),
            'last_error' => null,
        ]);

        ProcessSimkopdesOutbox::dispatch($outbox->id);

        return $outbox->refresh();
    }

    public function enqueueCooperativeSync(Cooperative $cooperative): ?SimkopdesOutbox
    {
        if (! (bool) config('simkopdes.enabled')) {
            return null;
        }

        if (! $cooperative->nik) {
            return null;
        }

        $endpointTemplate = (string) config('simkopdes.endpoints.sync_cooperative_by_nikop');
        $endpoint = str_replace('{nikop}', (string) $cooperative->nik, $endpointTemplate);

        return $this->enqueue($endpoint, [], $cooperative, 'GET');
    }

    public function countEligibleInitialActivationMembers(Cooperative $cooperative): int
    {
        $statuses = (array) config('simkopdes.initial_activation_members.statuses', ['active']);

        return (int) Member::query()
            ->where('cooperative_id', $cooperative->id)
            ->whereNotNull('nik')
            ->where('nik', '!=', '')
            ->when($statuses !== [], fn (Builder $query) => $query->whereIn('membership_status', $statuses))
            ->count();
    }

    public function initialActivationRequestCount(Cooperative $cooperative, ?int $chunkSize = null): int
    {
        $eligibleCount = $this->countEligibleInitialActivationMembers($cooperative);
        if ($eligibleCount === 0) {
            return 0;
        }

        $chunkSize = max(1, $chunkSize ?? (int) config('simkopdes.initial_activation_members.chunk_size', 50));

        return (int) ceil($eligibleCount / $chunkSize);
    }

    /**
     * Enqueue PDF §8 bulk member initial activation (one outbox item per chunk).
     *
     * @return Collection<int, SimkopdesOutbox>
     */
    public function enqueueInitialActivationMembers(Cooperative $cooperative, ?int $chunkSize = null): Collection
    {
        if (! (bool) config('simkopdes.enabled')) {
            return collect();
        }

        $nikop = trim((string) $cooperative->nik);
        if ($nikop === '') {
            return collect();
        }

        $endpoint = (string) config('simkopdes.endpoints.sync_initial_activation_cooperative_member');
        if ($endpoint === '') {
            return collect();
        }

        $chunkSize = max(1, $chunkSize ?? (int) config('simkopdes.initial_activation_members.chunk_size', 50));
        $statuses = (array) config('simkopdes.initial_activation_members.statuses', ['active']);

        $members = Member::query()
            ->where('cooperative_id', $cooperative->id)
            ->whereNotNull('nik')
            ->where('nik', '!=', '')
            ->when($statuses !== [], fn (Builder $query) => $query->whereIn('membership_status', $statuses))
            ->orderBy('id')
            ->get();

        if ($members->isEmpty()) {
            return collect();
        }

        $outboxes = collect();

        foreach ($members->chunk($chunkSize) as $chunk) {
            $payload = $this->memberPayloadMapper->initialActivation($cooperative, $chunk);

            if ($payload['anggota'] === []) {
                continue;
            }

            $outboxes->push($this->enqueue($endpoint, $payload, $cooperative, 'POST'));
        }

        return $outboxes;
    }

    public function enqueueCooperativeSaving(SavingTransaction $transaction): ?SimkopdesOutbox
    {
        if (! (bool) config('simkopdes.enabled')) {
            return null;
        }

        $endpoint = (string) config('simkopdes.endpoints.sync_cooperative_saving');
        if ($endpoint === '') {
            return null;
        }

        $payload = $this->savingPayloadMapper->cooperativeSaving($transaction);
        if ($payload === null) {
            return null;
        }

        return $this->enqueue($endpoint, $payload, $transaction);
    }

    /**
     * Enqueue PDF §10 daily product transaction report for a cooperative + date range.
     */
    public function enqueueProductTransaction(Cooperative $cooperative, Carbon $start, Carbon $end): ?SimkopdesOutbox
    {
        if (! (bool) config('simkopdes.enabled')) {
            return null;
        }

        $endpoint = (string) config('simkopdes.endpoints.sync_product_transaction');
        if ($endpoint === '') {
            return null;
        }

        $payload = $this->productTransactionPayloadMapper->productTransaction($cooperative, $start, $end);
        if ($payload === null) {
            return null;
        }

        return $this->enqueue($endpoint, $payload, $cooperative);
    }

    /**
     * Enqueue PDF §7 financial report (standar KDKMP) for a cooperative + period.
     */
    public function enqueueFinancialReport(Cooperative $cooperative, Carbon $start, Carbon $end): ?SimkopdesOutbox
    {
        if (! (bool) config('simkopdes.enabled')) {
            return null;
        }

        $endpoint = (string) config('simkopdes.endpoints.sync_financial_report');
        if ($endpoint === '') {
            return null;
        }

        $payload = $this->financialReportPayloadMapper->financialReport($cooperative, $start, $end);
        if ($payload === null) {
            return null;
        }

        return $this->enqueue($endpoint, $payload, $cooperative);
    }

    public function dispatchPending(int $limit = 100): int
    {
        SimkopdesOutbox::markExhaustedAsFailed();

        $items = SimkopdesOutbox::query()
            ->dueForDispatch()
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($items as $item) {
            ProcessSimkopdesOutbox::dispatch($item->id);
        }

        return $items->count();
    }
}
