<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\Pages\ViewCooperative;
use App\Models\Cooperative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionTeam;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Umum Sejahtera',
        'slug' => 'koperasi-sejahtera',
        'status' => 'active',
        'type' => CooperativeType::Umum,
        'phone' => '0811111111',
        'legal_number' => 'AHU-001',
        'address' => 'Jalan Lama 1',
        'latitude' => -6.2,
        'longitude' => 106.8,
    ]);
});

/** @param array<int, string> $permissions */
function profileUser(Cooperative $cooperative, array $permissions): User
{
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    $role = Role::findOrCreate('profil-'.implode('-', $permissions), 'web');
    foreach ($permissions as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        $role->givePermissionTo($permission);
    }
    PermissionTeam::syncUserRoles($user, [$role->id]);
    PermissionTeam::activate((int) $cooperative->id);
    $user->unsetRelation('roles');

    return $user;
}

function openProfilePanel(User $user, Cooperative $cooperative, string $panel = 'koperasi'): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel($panel));
    Filament::setTenant($cooperative, isQuiet: true);
}

function cardAction(string $card, string $name): TestAction
{
    return TestAction::make($name)->schemaComponent($card, 'infolist');
}

const PROFILE_EDITOR = ['ViewAny:Cooperative', 'View:Cooperative', 'Update:Cooperative'];

it('membuka profil langsung dari menu Data Koperasi', function () {
    openProfilePanel(profileUser($this->cooperative, PROFILE_EDITOR), $this->cooperative);

    $this->withoutVite()
        ->get(CooperativeResource::getUrl('index', panel: 'koperasi', tenant: $this->cooperative))
        ->assertRedirect(CooperativeResource::getUrl('view', ['record' => $this->cooperative], panel: 'koperasi', tenant: $this->cooperative));
});

it('tetap menampilkan daftar untuk superadmin', function () {
    openProfilePanel(User::factory()->ops()->create(), $this->cooperative);

    $this->withoutVite()
        ->get(CooperativeResource::getUrl('index', panel: 'koperasi', tenant: $this->cooperative))
        ->assertOk();
});

it('menampilkan tiga kartu profil tanpa mengulang dokumen', function () {
    openProfilePanel(profileUser($this->cooperative, PROFILE_EDITOR), $this->cooperative);

    $this->withoutVite()
        ->get(CooperativeResource::getUrl('view', ['record' => $this->cooperative], panel: 'koperasi', tenant: $this->cooperative))
        ->assertOk()
        ->assertSeeInOrder(['Identitas Koperasi', 'Kontak', 'Lokasi'])
        ->assertDontSee('Dokumen AD')
        ->assertSee('Ubah identitas koperasi')
        ->assertSee('0811111111');
});

it('mengubah satu kartu tanpa menyentuh data kartu lain', function () {
    openProfilePanel(profileUser($this->cooperative, PROFILE_EDITOR), $this->cooperative);

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->getKey()])
        ->mountAction(cardAction('contact', 'editContact'))
        ->assertSchemaStateSet(['phone' => '0811111111'])
        ->setActionData(['phone' => '0822222222', 'email' => 'halo@koperasi.test'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified('Data koperasi tersimpan');

    $this->cooperative->refresh();

    expect($this->cooperative->phone)->toBe('0822222222')
        ->and($this->cooperative->email)->toBe('halo@koperasi.test')
        ->and($this->cooperative->name)->toBe('Koperasi Umum Sejahtera')
        ->and($this->cooperative->address)->toBe('Jalan Lama 1');
});

it('mengubah identitas dan memvalidasinya', function () {
    openProfilePanel(profileUser($this->cooperative, PROFILE_EDITOR), $this->cooperative);

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->getKey()])
        ->callAction(cardAction('identity', 'editIdentity'), ['name' => ''])
        ->assertHasFormErrors(['name' => 'required']);

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->getKey()])
        ->callAction(cardAction('identity', 'editIdentity'), ['name' => 'Koperasi Baru', 'legal_number' => 'AHU-001'])
        ->assertHasNoFormErrors();

    expect($this->cooperative->refresh()->name)->toBe('Koperasi Baru')
        ->and($this->cooperative->phone)->toBe('0811111111');
});

it('mempertahankan koordinat saat alamat diubah', function () {
    openProfilePanel(profileUser($this->cooperative, PROFILE_EDITOR), $this->cooperative);

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->getKey()])
        ->callAction(cardAction('location', 'editLocation'), ['address' => 'Jalan Baru 2'])
        ->assertHasNoFormErrors();

    $this->cooperative->refresh();

    expect($this->cooperative->address)->toBe('Jalan Baru 2')
        ->and((float) $this->cooperative->latitude)->toBe(-6.2)
        ->and((float) $this->cooperative->longitude)->toBe(106.8);
});

it('mengisi RT, RW, dan kode pos dari kartu Lokasi', function () {
    openProfilePanel(profileUser($this->cooperative, PROFILE_EDITOR), $this->cooperative);

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->getKey()])
        ->callAction(cardAction('location', 'editLocation'), ['postal_code' => '155'])
        ->assertHasFormErrors(['postal_code' => 'digits']);

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->getKey()])
        ->callAction(cardAction('location', 'editLocation'), ['rt' => '001', 'rw' => '002', 'postal_code' => '15560'])
        ->assertHasNoFormErrors();

    $this->cooperative->refresh();

    expect($this->cooperative->rt)->toBe('001')
        ->and($this->cooperative->rw)->toBe('002')
        ->and($this->cooperative->postal_code)->toBe('15560')
        ->and($this->cooperative->address)->toBe('Jalan Lama 1');
});

it('mengarahkan menu Data Koperasi langsung ke profil hanya untuk pengelola', function () {
    $viewUrl = CooperativeResource::getUrl('view', ['record' => $this->cooperative], panel: 'koperasi', tenant: $this->cooperative);

    openProfilePanel(profileUser($this->cooperative, PROFILE_EDITOR), $this->cooperative);
    expect(CooperativeResource::getNavigationUrl())->toBe($viewUrl);

    openProfilePanel(User::factory()->ops()->create(), $this->cooperative);
    expect(CooperativeResource::getNavigationUrl())
        ->toBe(CooperativeResource::getUrl('index', panel: 'koperasi', tenant: $this->cooperative));
});

it('menyembunyikan ikon pensil dari pengguna tanpa izin ubah', function () {
    openProfilePanel(profileUser($this->cooperative, ['ViewAny:Cooperative', 'View:Cooperative']), $this->cooperative);

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->getKey()])
        ->assertSee('0811111111')
        ->assertDontSee('Ubah identitas koperasi')
        ->assertDontSee('Ubah kontak')
        ->assertDontSee('Ubah lokasi');
});

it('tidak mengubah tampilan detail di panel dinas', function () {
    $kdkmp = Cooperative::create(['name' => 'KDKMP Contoh', 'slug' => 'kdkmp-contoh', 'status' => 'active', 'type' => CooperativeType::KDKMP]);
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    $this->withoutVite()
        ->get(CooperativeResource::getUrl('view', ['record' => $kdkmp], panel: 'superadmin'))
        ->assertOk()
        ->assertSee('Informasi Koperasi')
        ->assertDontSee('Ubah identitas koperasi');
});

it('menaruh tab Dokumen di sebelah Profil hanya di panel koperasi', function (string $panel, array $expected, int $total) {
    Filament::setCurrentPanel(Filament::getPanel($panel));

    $relations = CooperativeResource::getRelations();

    expect(array_map('class_basename', array_slice(array_values($relations), 0, 2)))->toBe($expected)
        ->and($relations)->toHaveCount($total)
        ->toHaveKey('monitorings');
})->with([
    'admin' => ['admin', ['DocumentsRelationManager', 'MonitoringResultsRelationManager'], 6],
    'koperasi' => ['koperasi', ['DocumentsRelationManager', 'MonitoringResultsRelationManager'], 6],
    'dinas' => ['superadmin', ['OfficialsRelationManager', 'BusinessActivitiesRelationManager'], 5],
]);
