<?php

declare(strict_types=1);

use App\Enums\Affiliation;
use App\Filament\Navigation\CooperativeMenu;
use App\Models\Role;
use App\Models\User;
use App\Onboarding\CooperativeOnboarding;
use App\Support\PermissionTeam;
use Database\Seeders\CooperativeOnboardingSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Wallacemartinss\FilamentOnboarding\Facades\Onboarding;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingCondition;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingFlow;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingStep;
use Wallacemartinss\FilamentOnboarding\Resources\OnboardingFlows\Pages\ListOnboardingFlows;

it('memasang panduan persiapan untuk tiap panel koperasi lewat migrasi', function (): void {
    $flows = OnboardingFlow::query()->withCount('steps')->get()->keyBy('key');

    foreach (CooperativeMenu::PANELS as $panelId) {
        $flow = $flows->get(CooperativeOnboardingSeeder::flowKey($panelId));

        expect($flow)->not->toBeNull()
            ->and($flow->panel_id)->toBe($panelId)
            ->and($flow->steps_count)->toBe(7);
    }
});

it('mengizinkan operator platform dan super admin menulis panduan', function (User $user): void {
    foreach ([OnboardingFlow::class, OnboardingStep::class, OnboardingCondition::class] as $model) {
        expect($user->can('viewAny', $model))->toBeTrue()
            ->and($user->can('create', $model))->toBeTrue();
    }
})->with([
    'operator platform' => fn (): User => User::factory()->ops()->create(),
    'super admin' => function (): User {
        PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
        $user = User::factory()->dinas()->create();
        $user->assignRole(Role::findOrCreate((string) config('filament-shield.super_admin.name'), 'web'));

        return $user;
    },
]);

it('menolak staf dinas biasa menulis panduan', function (): void {
    $dinas = User::factory()->dinas()->create();

    foreach ([OnboardingFlow::class, OnboardingStep::class, OnboardingCondition::class] as $model) {
        expect($dinas->can('viewAny', $model))->toBeFalse()
            ->and($dinas->can('create', $model))->toBeFalse();
    }

    $this->actingAs($dinas)
        ->get(route('filament.superadmin.resources.onboarding-flows.index'))
        ->assertForbidden();
});

it('menampilkan daftar panduan di panel dinas untuk operator platform', function (): void {
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    Livewire::test(ListOnboardingFlows::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords(OnboardingFlow::query()->get());
});

it('melewati onboarding hanya untuk operator platform', function (): void {
    CooperativeOnboarding::forCooperativePanel()->boot(Filament::getPanel('koperasi'));

    expect(Onboarding::shouldSkip(User::factory()->ops()->create()))->toBeTrue()
        ->and(Onboarding::shouldSkip(User::factory()->create(['affiliation' => Affiliation::Cooperative])))->toBeFalse()
        ->and(Onboarding::shouldSkip(User::factory()->dinas()->create()))->toBeFalse();
});
