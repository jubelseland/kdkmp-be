<?php

use App\Enums\CooperativeType;
use App\Enums\RoleAudience;
use App\Filament\Resources\Cooperatives\Pages\ViewCooperative;
use App\Models\Cooperative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Employment\EmploymentAccess;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cooperative = Cooperative::query()->create(['name' => 'Koperasi Pegawai Uji', 'type' => CooperativeType::Umum]);
    Filament::setCurrentPanel(Filament::getPanel('superadmin-umum'));
});

it('is off until ops turns it on for one cooperative', function () {
    $other = Cooperative::query()->create(['name' => 'Koperasi Lain', 'type' => CooperativeType::Umum]);
    $access = app(EmploymentAccess::class);

    expect($access->enabledFor($this->cooperative->id))->toBeFalse()
        ->and($access->enabledFor(null))->toBeFalse()
        ->and(fn () => $access->assertEnabled($this->cooperative->id))->toThrow(RuntimeException::class);

    $this->actingAs(User::factory()->ops()->approved()->create());

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->id])
        ->assertActionVisible('toggleEmployeeFeatures')
        ->callAction('toggleEmployeeFeatures')
        ->assertNotified('Fitur pegawai menyala');

    expect($access->enabledFor($this->cooperative->id))->toBeTrue()
        ->and($access->enabledFor($other->id))->toBeFalse();

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->id])
        ->callAction('toggleEmployeeFeatures')
        ->assertNotified('Fitur pegawai dimatikan');

    expect($access->enabledFor($this->cooperative->id))->toBeFalse();
});

it('hides the switch from dinas and rejects them on the server', function () {
    $dinas = User::factory()->dinas()->create();
    $role = Role::findOrCreate('dinas-uji', 'web', RoleAudience::Platform);
    foreach (['ViewAny:Cooperative', 'View:Cooperative', 'Update:Cooperative'] as $name) {
        $role->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }
    PermissionTeam::syncUserRoles($dinas, [$role->id]);
    $this->actingAs($dinas);

    Livewire::test(ViewCooperative::class, ['record' => $this->cooperative->id])
        ->assertActionHidden('toggleEmployeeFeatures');

    expect(fn () => app(EmploymentAccess::class)->setEnabled($dinas, $this->cooperative, true))
        ->toThrow(RuntimeException::class)
        ->and($this->cooperative->refresh()->employee_features_enabled)->toBeFalse();
});

it('is not available for village cooperatives', function () {
    $village = Cooperative::query()->create(['name' => 'KDKMP Uji', 'type' => CooperativeType::KDKMP]);

    expect(app(EmploymentAccess::class)->canSwitch(User::factory()->ops()->create(), $village))->toBeFalse();
});

it('cannot be changed through mass assignment', function () {
    $this->cooperative->update(['employee_features_enabled' => true]);

    expect($this->cooperative->refresh()->employee_features_enabled)->toBeFalse();
});
