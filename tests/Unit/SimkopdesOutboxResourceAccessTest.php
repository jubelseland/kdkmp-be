<?php

use App\Filament\Superadmin\Resources\SimkopdesOutboxes\SimkopdesOutboxResource;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('allows platform superadmin to access simkopdes outbox resource', function (): void {
    $user = User::factory()->create([
        'cooperative_id' => null,
    ]);

    Auth::login($user);

    expect(SimkopdesOutboxResource::canAccess())->toBeTrue();
});

it('denies cooperative admin from accessing simkopdes outbox resource', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Test',
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    Auth::login($user);

    expect(SimkopdesOutboxResource::canAccess())->toBeFalse();
});
