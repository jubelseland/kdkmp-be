<?php

use App\Models\Activity;
use App\Models\SimkopdesOutbox;
use App\Support\Health\ActivityLogGrowthCheck;
use App\Support\Health\SimkopdesOutboxFailedCheck;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Health\Enums\Status;

uses(RefreshDatabase::class);

function createActivities(int $count, string $subjectType = 'App\Models\Product'): void
{
    foreach (range(1, $count) as $_) {
        Activity::query()->create([
            'log_name' => 'Resource',
            'description' => 'Test',
            'event' => 'Updated',
            'subject_type' => $subjectType,
            'properties' => [],
        ]);
    }
}

it('activity log growth check ok saat pertumbuhan wajar', function (): void {
    createActivities(3);

    $result = ActivityLogGrowthCheck::new()->warnWhenRowsPerDayAbove(5)->failWhenRowsPerDayAbove(10)->run();

    expect($result->status)->toBe(Status::ok());
});

it('activity log growth check warning dan failed saat melewati ambang serta menyebut sumber terbesar', function (): void {
    createActivities(6, 'App\Models\SimkopdesOutbox');

    $check = ActivityLogGrowthCheck::new()->warnWhenRowsPerDayAbove(5)->failWhenRowsPerDayAbove(10);
    $warning = $check->run();

    expect($warning->status)->toBe(Status::warning())
        ->and($warning->getNotificationMessage())->toContain('SimkopdesOutbox');

    createActivities(6, 'App\Models\SimkopdesOutbox');

    expect($check->run()->status)->toBe(Status::failed());
});

it('activity log growth check mengabaikan baris lebih dari 24 jam', function (): void {
    createActivities(3);
    Activity::query()->update(['created_at' => now()->subDays(2)]);

    $result = ActivityLogGrowthCheck::new()->warnWhenRowsPerDayAbove(0)->run();

    expect($result->status)->toBe(Status::ok());
});

it('outbox failed check mengikuti jumlah item gagal', function (): void {
    $check = SimkopdesOutboxFailedCheck::new()->warnWhenFailedMoreThan(0)->failWhenFailedMoreThan(1);

    expect($check->run()->status)->toBe(Status::ok());

    SimkopdesOutbox::query()->create(['endpoint' => '/a', 'http_method' => 'POST', 'status' => 'failed']);
    SimkopdesOutbox::query()->create(['endpoint' => '/b', 'http_method' => 'POST', 'status' => 'pending']);

    expect($check->run()->status)->toBe(Status::warning());

    SimkopdesOutbox::query()->create(['endpoint' => '/c', 'http_method' => 'POST', 'status' => 'failed']);

    expect($check->run()->status)->toBe(Status::failed());
});

it('menjadwalkan prune failed_jobs, job_batches, dan token Sanctum', function (): void {
    $commands = collect(app(Schedule::class)->events())
        ->map(fn ($event): string => $event->command ?? '')
        ->filter();

    foreach (['queue:prune-failed', 'queue:prune-batches', 'sanctum:prune-expired'] as $command) {
        expect($commands->contains(fn (string $c): bool => str_contains($c, $command)))->toBeTrue($command);
    }
});
