<?php

use App\Filament\Superadmin\Resources\SimkopdesOutboxes\SimkopdesOutboxResource;
use App\Models\Activity;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

uses(RefreshDatabase::class);

it('menjadwalkan prune activity log harian dan mingguan', function () {
    $commands = collect(app(Schedule::class)->events())
        ->map(fn ($event): string => $event->command ?? '')
        ->filter()
        ->values();

    expect($commands->contains(fn (string $command): bool => str_contains($command, 'filament-logger:prune')))
        ->toBeTrue();

    expect($commands->contains(
        fn (string $command): bool => str_contains($command, 'filament-logger:prune')
            && str_contains($command, 'journal_audit')
            && str_contains($command, 'impersonation')
    ))->toBeTrue();
});

it('memakai retensi 90 hari dan mengecualikan audit trail penting', function () {
    expect(config('filament-logger.pruning.days'))->toBe(90)
        ->and(config('filament-logger.pruning.except'))->toEqualCanonicalizing([
            'journal_audit',
            'impersonation',
        ])
        ->and(config('filament-logger.notifications.enabled'))->toBeFalse();
});

it('tidak mencatat perubahan antrean SIMKOPDES outbox ke activity log', function () {
    expect(config('filament-logger.resources.exclude'))
        ->toContain(SimkopdesOutboxResource::class);
});

it('resource bermodel teknis wajib dikecualikan dari log atau dikecualikan secara sadar', function () {
    /** Model teknis yang sengaja tetap dicatat, beserta alasannya. */
    $sengajaDicatat = [
        // Perlu ditinjau superadmin; volume kecil (bukan polling per menit).
        'PaymentGatewayCallbackEvent',
    ];

    $excluded = config('filament-logger.resources.exclude');

    $violations = collect(Filament::getPanels())
        ->flatMap(fn ($panel): array => $panel->getResources())
        ->unique()
        ->filter(fn (string $resource): bool => ! in_array($resource, $excluded, true))
        ->map(fn (string $resource): ?string => $resource::getModel() ? class_basename($resource::getModel()) : null)
        ->filter(fn (?string $name): bool => $name !== null
            && preg_match('/(Outbox|Queue|Job|Session|Heartbeat|Attempt|Callback|Webhook|Sync|Cache|Throttle)/i', $name) === 1
            && ! in_array($name, $sengajaDicatat, true))
        ->values()
        ->all();

    expect($violations)->toBe([], 'Model teknis ini akan membanjiri activity_log. Tambahkan ke filament-logger.resources.exclude atau daftar $sengajaDicatat di test ini: '.implode(', ', $violations));
});

it('menjadwalkan prune riwayat health check', function () {
    $commands = collect(app(Schedule::class)->events())
        ->map(fn ($event): string => $event->command ?? '')
        ->filter();

    expect($commands->contains(
        fn (string $command): bool => str_contains($command, 'model:prune')
            && str_contains($command, HealthCheckResultHistoryItem::class)
    ))->toBeTrue();
});

it('prune menghapus resource lama tetapi mempertahankan journal_audit', function () {
    Activity::query()->create([
        'log_name' => 'Resource',
        'description' => 'Old resource activity',
        'event' => 'Updated',
        'properties' => [],
        'created_at' => now()->subDays(100),
        'updated_at' => now()->subDays(100),
    ]);

    Activity::query()->create([
        'log_name' => 'journal_audit',
        'description' => 'Old journal audit',
        'event' => 'updated',
        'properties' => [],
        'created_at' => now()->subDays(100),
        'updated_at' => now()->subDays(100),
    ]);

    Activity::query()->create([
        'log_name' => 'Resource',
        'description' => 'Recent resource activity',
        'event' => 'Updated',
        'properties' => [],
        'created_at' => now()->subDays(10),
        'updated_at' => now()->subDays(10),
    ]);

    Artisan::call('filament-logger:prune');

    expect(Activity::query()->where('log_name', 'Resource')->where('description', 'Old resource activity')->exists())
        ->toBeFalse()
        ->and(Activity::query()->where('log_name', 'journal_audit')->exists())->toBeTrue()
        ->and(Activity::query()->where('description', 'Recent resource activity')->exists())->toBeTrue();
});
