<?php

use App\Enums\CooperativeType;
use App\Models\Activity;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\ImpersonationRedirect;
use STS\FilamentImpersonate\Facades\Impersonation;

it('falls back to home when user has no cooperative', function (): void {
    $user = User::factory()->make([
        'cooperative_id' => null,
    ]);

    expect(ImpersonationRedirect::urlFor($user))->toBe(url('/'));
});

it('allows only superadmin to impersonate', function (): void {
    $superadmin = User::factory()->create(['cooperative_id' => null]);
    $cooperativeUser = User::factory()->create([
        'cooperative_id' => Cooperative::create([
            'village_id' => null,
            'name' => 'Koperasi Auth Test',
            'type' => CooperativeType::KDKMP,
            'status' => 'active',
        ])->id,
    ]);

    expect($superadmin->canImpersonate())->toBeTrue()
        ->and($cooperativeUser->canImpersonate())->toBeFalse();
});

it('only allows approved cooperative users to be impersonated', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Target Test',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $approved = User::factory()->approved()->create([
        'cooperative_id' => $cooperative->id,
    ]);
    $pending = User::factory()->pending()->create([
        'cooperative_id' => $cooperative->id,
    ]);
    $superadmin = User::factory()->create([
        'cooperative_id' => null,
    ]);

    expect($approved->canBeImpersonated())->toBeTrue()
        ->and($pending->canBeImpersonated())->toBeFalse()
        ->and($superadmin->canBeImpersonated())->toBeFalse();
});

it('redirects kdkmp users to the admin tenant panel', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Merah Redirect',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $user = User::factory()->approved()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    $url = ImpersonationRedirect::urlFor($user);

    expect($url)->toContain('/admin/')
        ->and($url)->toContain($cooperative->slug);
});

it('redirects umum users to the koperasi tenant panel', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Umum Redirect',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $user = User::factory()->approved()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    $url = ImpersonationRedirect::urlFor($user);

    expect($url)->toContain('/koperasi/')
        ->and($url)->toContain($cooperative->slug);
});

it('logs enter and leave impersonation activity', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'name' => 'Koperasi Audit Impersonate',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $superadmin = User::factory()->create(['cooperative_id' => null]);
    $target = User::factory()->approved()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    $this->actingAs($superadmin);

    expect(Impersonation::enter($superadmin, $target, 'web'))->toBeTrue();

    expect(Activity::query()->where('log_name', 'impersonation')->where('event', 'entered')->exists())->toBeTrue();

    expect(Impersonation::leave())->toBeTrue();

    expect(Activity::query()->where('log_name', 'impersonation')->where('event', 'left')->exists())->toBeTrue();
});
