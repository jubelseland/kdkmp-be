<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\AuthPanelRedirect;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\UsesDigikopBrand;

uses(RefreshDatabase::class, UsesDigikopBrand::class);

it('hides panels DIGIKOP does not use from visitors and ops', function (string $path) {
    $this->withoutVite()->get($path)->assertNotFound();

    $this->actingAs(User::factory()->ops()->approved()->create())
        ->get($path)
        ->assertNotFound();
})->with(['/admin', '/dinas', '/pimpinan']);

it('keeps only the panels DIGIKOP needs open for ops', function () {
    $ops = User::factory()->ops()->approved()->create();

    $open = collect(Filament::getPanels())
        ->filter(fn ($panel): bool => $ops->canAccessPanel($panel))
        ->keys()
        ->sort()
        ->values()
        ->all();

    expect($open)->toBe(['koperasi', 'ops', 'superadmin-umum']);
});

it('sends users to a panel that is still open after login', function () {
    $cooperative = Cooperative::query()->create(['name' => 'KPRI Uji', 'type' => CooperativeType::Umum]);
    $manager = User::factory()->approved()->create(['cooperative_id' => $cooperative->id]);
    $dinas = User::factory()->dinas()->create();

    expect(AuthPanelRedirect::urlFor($manager))->toBe(Filament::getPanel('koperasi')->getUrl())
        ->and(AuthPanelRedirect::urlFor($manager, authPortal: 'kdkmp'))->toBe(Filament::getPanel('koperasi')->getUrl())
        ->and(AuthPanelRedirect::urlFor($dinas))->toBe(Filament::getPanel('superadmin-umum')->getUrl());

    $this->actingAs($dinas)
        ->get(route('dashboard'))
        ->assertRedirect(Filament::getPanel('superadmin-umum')->getUrl());
});
