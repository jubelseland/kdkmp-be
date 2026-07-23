<?php

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Resources\SimkopdesOutboxes\Pages\ListSimkopdesOutboxes;
use App\Filament\Superadmin\Resources\SimkopdesOutboxes\SimkopdesOutboxResource;
use App\Models\Cooperative;
use App\Models\SimkopdesOutbox;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('eager loads related morph untuk mencegah lazy loading di list outbox', function (): void {
    $eagerLoads = SimkopdesOutboxResource::getEloquentQuery()->getEagerLoads();

    expect($eagerLoads)->toHaveKey('related')
        ->and($eagerLoads['related'])->toBeInstanceOf(Closure::class);
});

it('menampilkan list antrian simkopdes tanpa LazyLoadingViolationException', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-outbox-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Outbox Test',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    SimkopdesOutbox::query()->create([
        'endpoint' => '/api/technology-provider-member/sync-cooperative',
        'http_method' => 'POST',
        'related_type' => Cooperative::class,
        'related_id' => $cooperative->id,
        'payload_json' => ['nik' => $cooperative->nik],
        'status' => 'pending',
        'attempts' => 0,
    ]);

    $user = User::factory()->create([
        'cooperative_id' => null,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($user);

    Livewire::test(ListSimkopdesOutboxes::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords(SimkopdesOutbox::query()->get())
        ->assertSee('Koperasi Outbox Test');
});

it('menghasilkan label koperasi dari related yang sudah di-eager load', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-label-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Label Test',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $outbox = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/technology-provider-member/sync-cooperative',
        'http_method' => 'POST',
        'related_type' => Cooperative::class,
        'related_id' => $cooperative->id,
        'payload_json' => [],
        'status' => 'pending',
        'attempts' => 0,
    ]);

    $loaded = SimkopdesOutbox::query()
        ->with([
            'related' => fn (MorphTo $morphTo) => $morphTo->morphWith([]),
        ])
        ->findOrFail($outbox->id);

    expect($loaded->cooperativeLabel())->toBe('Koperasi Label Test')
        ->and($outbox->fresh()->cooperativeLabel())->toBeNull();
});
