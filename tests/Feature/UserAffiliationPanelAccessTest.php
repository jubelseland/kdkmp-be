<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Filament\Pimpinan\Pages\Dashboard as PimpinanDashboard;
use App\Models\Cooperative;
use App\Models\User;
use App\Support\AuthPanelRedirect;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Livewire\Volt\Volt as LivewireVolt;
use Spatie\Permission\Models\Role;

function affiliationPanelIds(): array
{
    return ['ops', 'pimpinan', 'superadmin', 'superadmin-umum', 'admin', 'koperasi'];
}

it('mengisi affiliation ops untuk user tanpa koperasi', function () {
    $user = User::factory()->create(['cooperative_id' => null]);

    expect($user->affiliation)->toBe(Affiliation::Ops)
        ->and($user->isSuperAdmin())->toBeTrue()
        ->and($user->isOps())->toBeTrue();
});

it('mengisi affiliation cooperative bila user terikat koperasi', function () {
    $cooperative = Cooperative::query()->create([
        'village_id' => null,
        'name' => 'Koperasi Affiliation',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);

    expect($user->affiliation)->toBe(Affiliation::Cooperative)
        ->and($user->isSuperAdmin())->toBeFalse()
        ->and($user->isCooperativeUser())->toBeTrue();
});

it('tidak menganggap dinas sebagai superadmin meski cooperative_id null', function () {
    $user = User::factory()->dinas()->create();

    expect($user->cooperative_id)->toBeNull()
        ->and($user->isSuperAdmin())->toBeFalse()
        ->and($user->isDinas())->toBeTrue()
        ->and($user->canAccessDinasWorkspace())->toBeTrue();
});

it('ops dapat masuk portal ops, pimpinan, workspace dinas, dan panel tenant koperasi', function () {
    $user = User::factory()->ops()->create();

    expect($user->canAccessPanel(Filament::getPanel('ops')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('pimpinan')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('superadmin')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('superadmin-umum')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('koperasi')))->toBeTrue();
});

it('dinas dapat masuk workspace dinas tetapi bukan panel tenant koperasi', function () {
    $user = User::factory()->dinas()->create();

    expect($user->canAccessPanel(Filament::getPanel('ops')))->toBeFalse()
        ->and($user->canAccessPanel(Filament::getPanel('pimpinan')))->toBeFalse()
        ->and($user->canAccessPanel(Filament::getPanel('superadmin')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('superadmin-umum')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse()
        ->and($user->canAccessPanel(Filament::getPanel('koperasi')))->toBeFalse();
});

it('pimpinan hanya dapat masuk portal pimpinan', function () {
    $user = User::factory()->pimpinan()->create();

    expect($user->canAccessPanel(Filament::getPanel('pimpinan')))->toBeTrue()
        ->and($user->canAccessPimpinanWorkspace())->toBeTrue();

    foreach (affiliationPanelIds() as $panelId) {
        if ($panelId === 'pimpinan') {
            continue;
        }

        expect($user->canAccessPanel(Filament::getPanel($panelId)))->toBeFalse();
    }
});

it('pengelola kdkmp hanya masuk panel admin', function () {
    $cooperative = Cooperative::query()->create([
        'village_id' => null,
        'name' => 'Koperasi Merah Panel',
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
    ]);
    setPermissionsTeamId($cooperative->id);
    $user->assignRole(Role::findOrCreate('pengurus_uji', 'web'));

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('koperasi')))->toBeFalse()
        ->and($user->canAccessPanel(Filament::getPanel('superadmin')))->toBeFalse()
        ->and($user->canAccessPanel(Filament::getPanel('pimpinan')))->toBeFalse();
});

it('dashboard ops diarahkan ke portal ops', function () {
    $user = User::factory()->ops()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(Filament::getPanel('ops')->getUrl());
});

it('dashboard dinas diarahkan ke path /dinas', function () {
    $user = User::factory()->dinas()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(Filament::getPanel('superadmin')->getUrl());

    expect(Filament::getPanel('superadmin')->getPath())->toBe('dinas');
});

it('dashboard pimpinan diarahkan ke path /pimpinan', function () {
    $user = User::factory()->pimpinan()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(Filament::getPanel('pimpinan')->getUrl());

    expect(Filament::getPanel('pimpinan')->getPath())->toBe('pimpinan');
});

it('login pimpinan diarahkan ke portal pimpinan', function () {
    $user = User::factory()->pimpinan()->create();

    LivewireVolt::test('auth.login')
        ->set('email', $user->email)
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertSet('processing', true);

    $this->assertAuthenticatedAs($user);
    expect(AuthPanelRedirect::urlFor($user))->toBe(Filament::getPanel('pimpinan')->getUrl());
});

it('menampilkan kondisi 274 KDKMP di dashboard pimpinan', function () {
    $user = User::factory()->pimpinan()->create();

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($user);

    // Kartu statistik memuat belakangan dengan skeleton; test ini memeriksa isi akhirnya.
    Livewire::withoutLazyLoading();

    Livewire::test(PimpinanDashboard::class)
        ->assertSuccessful()
        ->assertSee('Kondisi Koperasi Merah Putih')
        ->assertSee('Kondisi KDKMP')
        ->assertSee('Total KDKMP terdaftar')
        ->assertSee('274');
});

it('mengalihkan bookmark /superadmin ke /dinas', function () {
    $this->get('/superadmin')
        ->assertRedirect('/dinas');

    $this->get('/superadmin/login')
        ->assertRedirect('/dinas/login');
});

it('tetap memakai path /koperasi untuk pengelola koperasi umum', function () {
    expect(Filament::getPanel('koperasi')->getPath())->toBe('koperasi');
});

it('menolak akun pengelola yang belum diberi peran di panel koperasi', function (CooperativeType $type, string $panelId) {
    $cooperative = Cooperative::query()->create([
        'village_id' => null,
        'name' => 'Koperasi Tanpa Peran',
        'type' => $type,
        'status' => 'active',
    ]);
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    expect($user->canAccessPanel(Filament::getPanel($panelId)))->toBeFalse();

    setPermissionsTeamId($cooperative->id);
    $user->assignRole(Role::findOrCreate('pengurus_uji', 'web'));

    expect($user->fresh()->canAccessPanel(Filament::getPanel($panelId)))->toBeTrue();
})->with([
    'kdkmp' => [CooperativeType::KDKMP, 'admin'],
    'umum' => [CooperativeType::Umum, 'koperasi'],
]);
