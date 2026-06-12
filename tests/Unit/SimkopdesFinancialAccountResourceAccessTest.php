<?php

use App\Filament\Superadmin\Resources\SimkopdesFinancialAccounts\SimkopdesFinancialAccountResource;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('allows platform superadmin to access financial mapping resource', function (): void {
    $user = User::factory()->create([
        'cooperative_id' => null,
    ]);

    Auth::login($user);

    expect(SimkopdesFinancialAccountResource::canAccess())->toBeTrue();
});

it('denies cooperative admin from accessing financial mapping resource', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Test Mapping',
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    Auth::login($user);

    expect(SimkopdesFinancialAccountResource::canAccess())->toBeFalse();
});
