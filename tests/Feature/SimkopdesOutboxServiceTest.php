<?php

use App\Jobs\ProcessSimkopdesOutbox;
use App\Models\SimkopdesOutbox;
use App\Services\Simkopdes\SimkopdesOutboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('retries an outbox item and dispatches the job', function (): void {
    Queue::fake();

    $outbox = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/test',
        'http_method' => 'GET',
        'status' => 'failed',
        'last_error' => 'timeout',
        'attempts' => 2,
    ]);

    app(SimkopdesOutboxService::class)->retry($outbox);

    $outbox->refresh();

    expect($outbox->status)->toBe('pending')
        ->and($outbox->last_error)->toBeNull();

    Queue::assertPushed(ProcessSimkopdesOutbox::class, fn (ProcessSimkopdesOutbox $job): bool => $job->outboxId === $outbox->id);
});

it('dispatches pending outbox items', function (): void {
    Queue::fake();

    $pending = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/pending',
        'http_method' => 'GET',
        'status' => 'pending',
        'next_attempt_at' => now()->subMinute(),
    ]);

    SimkopdesOutbox::query()->create([
        'endpoint' => '/api/sent',
        'http_method' => 'GET',
        'status' => 'sent',
    ]);

    $count = app(SimkopdesOutboxService::class)->dispatchPending();

    expect($count)->toBe(1);

    Queue::assertPushed(ProcessSimkopdesOutbox::class, fn (ProcessSimkopdesOutbox $job): bool => $job->outboxId === $pending->id);
});
