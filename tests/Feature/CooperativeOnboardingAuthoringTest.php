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
use Wallacemartinss\FilamentOnboarding\Resources\OnboardingFlows\OnboardingFlowResource;
use Wallacemartinss\FilamentOnboarding\Resources\OnboardingFlows\Pages\EditOnboardingFlow;
use Wallacemartinss\FilamentOnboarding\Resources\OnboardingFlows\Pages\ListOnboardingFlows;
use Wallacemartinss\FilamentOnboarding\Resources\OnboardingFlows\RelationManagers\StepsRelationManager;

it('menamai tabel langkah dalam Bahasa Indonesia tanpa mengubah label tabel lain', function (): void {
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    $flow = OnboardingFlow::query()->where('key', CooperativeOnboardingSeeder::flowKey('koperasi'))->firstOrFail();

    $stepsTable = Livewire::test(StepsRelationManager::class, [
        'ownerRecord' => $flow,
        'pageClass' => EditOnboardingFlow::class,
    ])->instance()->getTable();

    $flowsTable = Livewire::test(ListOnboardingFlows::class)->instance()->getTable();

    expect($stepsTable->getModelLabel())->toBe('langkah')
        ->and($stepsTable->getPluralModelLabel())->toBe('langkah')
        ->and($flowsTable->getModelLabel())->toBe(OnboardingFlowResource::getModelLabel());
});

it('menyorot kepala tabel, bukan seluruh tabel, di setiap tur halaman daftar', function (): void {
    $tableStops = OnboardingFlow::query()->with('steps')->get()
        ->flatMap(fn (OnboardingFlow $flow) => $flow->steps)
        ->flatMap(fn (OnboardingStep $step): array => $step->tour_steps ?? [])
        ->filter(fn (array $stop): bool => ! str_ends_with((string) ($stop['target'] ?? ''), 'search'));

    expect($tableStops)->toHaveCount(6)
        ->and($tableStops->pluck('target')->unique()->all())->toBe(['custom'])
        ->and($tableStops->pluck('selector')->unique()->all())->toBe(['.fi-ta-header-ctn']);
});

it('memasang panduan persiapan untuk tiap panel koperasi lewat migrasi', function (): void {
    $flows = OnboardingFlow::query()->withCount('steps')->get()->keyBy('key');

    foreach (CooperativeMenu::PANELS as $panelId) {
        $flow = $flows->get(CooperativeOnboardingSeeder::flowKey($panelId));

        expect($flow)->not->toBeNull()
            ->and($flow->panel_id)->toBe($panelId)
            ->and($flow->steps_count)->toBe(7);
    }
});

it('mengizinkan operator platform menulis panduan', function (): void {
    $ops = User::factory()->ops()->create();

    foreach ([OnboardingFlow::class, OnboardingStep::class, OnboardingCondition::class] as $model) {
        expect($ops->can('viewAny', $model))->toBeTrue()
            ->and($ops->can('create', $model))->toBeTrue();
    }
});

it('menolak pengguna dinas menulis panduan, termasuk yang berperan super admin', function (User $dinas): void {
    foreach ([OnboardingFlow::class, OnboardingStep::class, OnboardingCondition::class] as $model) {
        expect($dinas->can('viewAny', $model))->toBeFalse()
            ->and($dinas->can('create', $model))->toBeFalse();
    }

    $this->actingAs($dinas)
        ->get(route('filament.ops.resources.onboarding-flows.index'))
        ->assertForbidden();
})->with([
    'staf dinas' => fn (): User => User::factory()->dinas()->create(),
    'dinas berperan super admin' => function (): User {
        PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
        $user = User::factory()->dinas()->create();
        $user->assignRole(Role::findOrCreate((string) config('filament-shield.super_admin.name'), 'web'));

        return $user;
    },
]);

it('menampilkan daftar panduan di panel ops untuk operator platform', function (): void {
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('ops'));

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
