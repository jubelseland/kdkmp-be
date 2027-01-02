<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Enums\RoleAudience;
use App\Filament\Resources\Agencies\AgencyResource;
use App\Filament\Resources\Agencies\Pages\ManageAgencies;
use App\Models\Agency;
use App\Models\Cooperative;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionTeam;
use Database\Seeders\AgencyPermissionSeeder;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function agencyCooperative(string $name, bool $enabled = true): Cooperative
{
    $cooperative = Cooperative::query()->create(['name' => $name, 'type' => CooperativeType::Umum, 'status' => 'active']);
    $cooperative->forceFill(['employee_features_enabled' => $enabled])->save();

    return $cooperative;
}

function actAsOfficial(Cooperative $cooperative, string $roleName): User
{
    $role = Role::findOrCreate($roleName, 'web', RoleAudience::Cooperative);
    (new AgencyPermissionSeeder)->run();

    $user = User::factory()->create([
        'cooperative_id' => $cooperative->id,
        'affiliation' => Affiliation::Cooperative,
        'status' => User::STATUS_APPROVED,
    ]);
    PermissionTeam::syncUserRoles($user, [$role->id]);

    test()->actingAs($user->fresh());
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative);
    PermissionTeam::activate((int) $cooperative->id);

    // Permintaan sungguhan menyalakan pembatas data per koperasi milik panel.
    test()->withoutVite()->get(AgencyResource::getUrl('index'))->assertOk()->assertSee('Data OPD');

    return $user;
}

beforeEach(function () {
    $this->cooperative = agencyCooperative('Koperasi Pegawai');
});

it('appears only when the employee features are on', function () {
    actAsOfficial($this->cooperative, 'Ketua');

    $this->cooperative->forceFill(['employee_features_enabled' => false])->save();
    Filament::setTenant($this->cooperative->fresh(), isQuiet: true);

    expect(AgencyResource::canAccess())->toBeFalse();
    $this->get(AgencyResource::getUrl('index'))->assertForbidden();
});

it('lets an official add, edit, and delete an agency', function () {
    actAsOfficial($this->cooperative, 'Ketua');

    Livewire::test(ManageAgencies::class)
        ->callAction('create', [
            'name' => 'Dinas Pendidikan',
            'code' => 'DINDIK',
            'treasurer_name' => 'Bendahara Uji',
            'treasurer_phone' => '081234567890',
        ])
        ->assertHasNoFormErrors();

    $agency = Agency::query()->sole();
    expect($agency->cooperative_id)->toBe($this->cooperative->id)
        ->and($agency->is_active)->toBeTrue();

    Livewire::test(ManageAgencies::class)
        ->callAction(TestAction::make(EditAction::class)->table($agency), ['name' => 'Dinas Pendidikan', 'is_active' => false])
        ->assertHasNoFormErrors();
    expect($agency->refresh()->is_active)->toBeFalse();

    Livewire::test(ManageAgencies::class)->callAction(TestAction::make(DeleteAction::class)->table($agency));
    expect(Agency::query()->count())->toBe(0);
});

it('rejects duplicates inside one cooperative but not across cooperatives', function () {
    $other = Agency::factory()->for(agencyCooperative('Koperasi Lain'))->create(['name' => 'Dinas Sosial', 'code' => 'DINSOS']);
    actAsOfficial($this->cooperative, 'Ketua');

    Livewire::test(ManageAgencies::class)
        ->loadTable()
        ->assertCanNotSeeTableRecords([$other])
        ->callAction('create', ['name' => 'Dinas Sosial', 'code' => 'DINSOS'])
        ->assertHasNoFormErrors()
        ->callAction('create', ['name' => ' dinas sosial ', 'code' => 'DINSOS'])
        ->assertHasFormErrors(['name' => 'unique', 'code' => 'unique']);

    expect(Agency::query()->where('cooperative_id', $this->cooperative->id)->count())->toBe(1);
});

it('allows several agencies without a code', function () {
    actAsOfficial($this->cooperative, 'Ketua');

    Livewire::test(ManageAgencies::class)
        ->callAction('create', ['name' => 'Dinas A'])
        ->assertHasNoFormErrors()
        ->callAction('create', ['name' => 'Dinas B'])
        ->assertHasNoFormErrors();
});

it('follows the role permissions', function () {
    $agency = Agency::factory()->for($this->cooperative)->create();
    actAsOfficial($this->cooperative, 'Bendahara');

    Livewire::test(ManageAgencies::class)
        ->loadTable()
        ->assertCanSeeTableRecords([$agency])
        ->assertActionHidden('create')
        ->assertActionHidden(TestAction::make(EditAction::class)->table($agency))
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($agency));
});
