<?php

use App\Enums\CooperativeType;
use App\Filament\Navigation\CooperativeSettings;
use App\Filament\Navigation\PlatformMenu;
use App\Filament\Resources\Cooperatives\Actions\ResetCooperativeDataAction;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Pages\ListCooperatives;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\AuthPanelRedirect;
use App\Support\UserDirectory;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\UsesDigikopBrand;

uses(RefreshDatabase::class, UsesDigikopBrand::class);

it('hides panels DIGIKOP does not use from visitors and ops', function (string $path) {
    $this->withoutVite()->get($path)->assertNotFound();

    $this->actingAs(User::factory()->ops()->approved()->create())
        ->get($path)
        ->assertNotFound();
})->with(['/admin', '/dinas', '/superadmin-umum', '/pimpinan']);

it('keeps only the panels DIGIKOP needs open for ops', function () {
    $ops = User::factory()->ops()->approved()->create();

    $open = collect(Filament::getPanels())
        ->filter(fn ($panel): bool => $ops->canAccessPanel($panel))
        ->keys()
        ->sort()
        ->values()
        ->all();

    expect($open)->toBe(['koperasi', 'ops']);
});

it('sends users to a panel that is still open after login', function () {
    $cooperative = Cooperative::query()->create(['name' => 'KPRI Uji', 'type' => CooperativeType::Umum]);
    $manager = User::factory()->approved()->create(['cooperative_id' => $cooperative->id]);
    $dinas = User::factory()->dinas()->create();

    expect(AuthPanelRedirect::urlFor($manager))->toBe(Filament::getPanel('koperasi')->getUrl())
        ->and(AuthPanelRedirect::urlFor($manager, authPortal: 'kdkmp'))->toBe(Filament::getPanel('koperasi')->getUrl())
        ->and(AuthPanelRedirect::urlFor($dinas))->toBe(route('home'));

    $this->actingAs($dinas)
        ->get(route('dashboard'))
        ->assertRedirect(route('home'));
});

it('opens the platform menus from the ops panel', function () {
    $this->withoutVite()->actingAs(User::factory()->ops()->approved()->create());

    $panel = Filament::getPanel('ops');
    Filament::setCurrentPanel($panel);

    foreach (PlatformMenu::resources() as $resource) {
        expect($panel->getResources())->toContain($resource);

        if ($resource::getParentResourceRegistration() === null) {
            $this->get($resource::getUrl('index', panel: 'ops'))->assertOk();
        }
    }

    $this->get(CooperativeResource::getUrl('create', panel: 'ops'))->assertOk();
    $this->get($panel->getUrl())
        ->assertOk()
        ->assertSee(['Data Koperasi', 'Artikel & Berita', CooperativeSettings::MENU_LABEL, 'Jenis Tabungan', 'Provinsi']);
});

it('manages general cooperatives from the ops panel, including data reset', function () {
    $general = Cooperative::query()->create(['name' => 'KPRI Uji', 'type' => CooperativeType::Umum]);
    $village = Cooperative::query()->create(['name' => 'KDKMP Uji', 'type' => CooperativeType::KDKMP]);

    $this->actingAs(User::factory()->ops()->approved()->create());
    Filament::setCurrentPanel(Filament::getPanel('ops'));

    Livewire::test(ListCooperatives::class)
        ->assertCanSeeTableRecords([$general])
        ->assertCanNotSeeTableRecords([$village]);

    expect(UserDirectory::managedCooperativeType())->toBe(CooperativeType::Umum)
        ->and(ResetCooperativeDataAction::isAvailable())->toBeTrue();
});
