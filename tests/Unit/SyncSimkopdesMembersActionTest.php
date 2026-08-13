<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Members\Actions\SyncSimkopdesMembersAction;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function bindCooperativeTenant(Cooperative $cooperative): void
{
    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    Auth::login($user);
    Filament::setTenant($cooperative, isQuiet: true);
}

it('shows sync simkopdes action when partnership is verified', function (): void {
    config()->set('simkopdes.enabled', true);

    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000220',
        'name' => 'Koperasi Uji',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
        'simkopdes_partnership_verified_at' => now(),
    ]);

    bindCooperativeTenant($cooperative);

    expect(SyncSimkopdesMembersAction::canShow())->toBeTrue();
});

it('hides sync simkopdes action when partnership is not verified', function (): void {
    config()->set('simkopdes.enabled', true);

    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000220',
        'name' => 'Koperasi Uji',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    bindCooperativeTenant($cooperative);

    expect(SyncSimkopdesMembersAction::canShow())->toBeFalse();
});
