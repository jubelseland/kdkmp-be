<?php

use App\Contracts\SimkopdesHttpClientInterface;
use App\Jobs\ProcessSimkopdesOutbox;
use App\Models\SimkopdesOutbox;
use App\Services\Simkopdes\SimkopdesCooperativeSyncService;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesOutboxService;
use App\Services\Simkopdes\SimkopdesResponseDecoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'simkopdes.enabled' => true,
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
        'simkopdes.outbox.max_attempts' => 3,
    ]);
});

function failingSimkopdesClient(): SimkopdesHttpClientInterface
{
    return new class implements SimkopdesHttpClientInterface
    {
        public function get(string $endpoint, array $query = []): array
        {
            throw new RuntimeException('SIMKOPDES down');
        }

        public function send(string $httpMethod, string $endpoint, array $payload, SimkopdesCrypto $crypto): array
        {
            throw new RuntimeException('SIMKOPDES down');
        }

        public function submitInstitutionPartnershipVerification(string $nikop, string $partnershipCode, string $pdfPath, SimkopdesCrypto $crypto): array
        {
            throw new RuntimeException('SIMKOPDES down');
        }
    };
}

function runOutboxJob(SimkopdesOutbox $outbox): void
{
    (new ProcessSimkopdesOutbox($outbox->id))->handle(
        failingSimkopdesClient(),
        app(SimkopdesResponseDecoder::class),
        app(SimkopdesCooperativeSyncService::class),
    );
}

it('mengembalikan item ke pending dengan backoff yang membesar saat gagal', function (): void {
    $outbox = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/test',
        'http_method' => 'POST',
        'status' => 'pending',
    ]);

    runOutboxJob($outbox);
    $outbox->refresh();

    expect($outbox->status)->toBe('pending')
        ->and($outbox->attempts)->toBe(1)
        ->and($outbox->last_error)->toBe('SIMKOPDES down')
        ->and((int) round(now()->diffInSeconds($outbox->next_attempt_at, false)))->toBeBetween(55, 60);

    runOutboxJob($outbox);
    $outbox->refresh();

    expect($outbox->attempts)->toBe(2)
        ->and((int) round(now()->diffInSeconds($outbox->next_attempt_at, false)))->toBeBetween(295, 300);
});

it('menandai item failed permanen setelah melewati batas percobaan', function (): void {
    $outbox = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/test',
        'http_method' => 'POST',
        'status' => 'pending',
        'attempts' => 2,
    ]);

    runOutboxJob($outbox);
    $outbox->refresh();

    expect($outbox->status)->toBe('failed')
        ->and($outbox->attempts)->toBe(3)
        ->and($outbox->next_attempt_at)->toBeNull();
});

it('tidak mengirim ulang item failed maupun yang sudah habis percobaan lewat command', function (): void {
    Queue::fake();

    $due = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/due',
        'http_method' => 'POST',
        'status' => 'pending',
        'attempts' => 1,
        'next_attempt_at' => now()->subMinute(),
    ]);

    $failed = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/failed',
        'http_method' => 'POST',
        'status' => 'failed',
        'attempts' => 1,
    ]);

    $exhausted = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/exhausted',
        'http_method' => 'POST',
        'status' => 'pending',
        'attempts' => 3,
        'next_attempt_at' => now()->subMinute(),
    ]);

    $this->artisan('simkopdes:process-outbox')->assertSuccessful();

    Queue::assertPushed(ProcessSimkopdesOutbox::class, 1);
    Queue::assertPushed(ProcessSimkopdesOutbox::class, fn (ProcessSimkopdesOutbox $job): bool => $job->outboxId === $due->id);

    expect($failed->refresh()->status)->toBe('failed')
        ->and($exhausted->refresh()->status)->toBe('failed')
        ->and($exhausted->next_attempt_at)->toBeNull();
});

it('retry manual mereset jumlah percobaan', function (): void {
    Queue::fake();

    $outbox = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/test',
        'http_method' => 'POST',
        'status' => 'failed',
        'attempts' => 3,
    ]);

    app(SimkopdesOutboxService::class)->retry($outbox);

    expect($outbox->refresh()->status)->toBe('pending')
        ->and($outbox->attempts)->toBe(0);
});
