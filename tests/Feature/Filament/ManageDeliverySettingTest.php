<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\DeliverySettings\DeliverySettingResource;
use App\Filament\Resources\DeliverySettings\Pages\ManageDeliverySetting;
use App\Models\Cooperative;
use App\Models\DeliverySetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function deliveryCooperative(string $slug): Cooperative
{
    return Cooperative::create([
        'name' => "Koperasi {$slug}",
        'slug' => $slug,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
}

function openDeliveryPanel(Cooperative $cooperative, ?User $user = null): void
{
    test()->actingAs($user ?? User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);
}

function deliveryForm(array $overrides = []): array
{
    return [
        'is_active' => true,
        'price_per_km' => 3000,
        'minimum_distance_km' => 4,
        'minimum_fee' => 8000,
        'weight_threshold_kg' => 5,
        'additional_fee' => 5000,
        'courier_share_percentage' => 80,
        'auto_assign_enabled' => true,
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->cooperative = deliveryCooperative('koperasi-ongkir');
});

it('langsung menampilkan formulir beserta menu samping pengaturan', function () {
    openDeliveryPanel($this->cooperative);

    $this->withoutVite()
        ->get(DeliverySettingResource::getUrl('index', panel: 'admin', tenant: $this->cooperative))
        ->assertOk()
        ->assertSee('Harga per kilometer')
        ->assertSee('masih Rp0')
        ->assertSee('fi-page-sub-navigation-sidebar', escape: false)
        ->assertDontSee('fi-ta-ctn', escape: false);
});

it('membuat setelan saat pertama kali disimpan', function () {
    openDeliveryPanel($this->cooperative);

    Livewire::test(ManageDeliverySetting::class)
        ->fillForm(deliveryForm())
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Ongkos kirim tersimpan');

    $setting = DeliverySetting::sole();

    expect($setting->cooperative_id)->toBe($this->cooperative->id)
        ->and((float) $setting->price_per_km)->toBe(3000.0)
        ->and((float) $setting->courier_share_percentage)->toBe(80.0)
        ->and($setting->is_active)->toBeTrue()
        ->and($setting->auto_assign_mode)->toBe(DeliverySetting::AUTO_ASSIGN_MODE_ROUND_ROBIN);
});

it('mengisi formulir dari setelan lama lalu memperbaruinya', function () {
    DeliverySetting::create(['cooperative_id' => $this->cooperative->id, ...deliveryForm(['price_per_km' => 2500])]);
    openDeliveryPanel($this->cooperative);

    Livewire::test(ManageDeliverySetting::class)
        ->assertSet('data.price_per_km', 2500)
        ->assertSet('data.minimum_fee', 8000)
        ->fillForm(['is_active' => false, 'minimum_fee' => 10000, 'auto_assign_enabled' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    $setting = DeliverySetting::sole();

    expect($setting->is_active)->toBeFalse()
        ->and((float) $setting->minimum_fee)->toBe(10000.0)
        ->and((float) $setting->price_per_km)->toBe(2500.0)
        ->and($setting->auto_assign_enabled)->toBeFalse()
        ->and($setting->auto_assign_mode)->toBe(DeliverySetting::AUTO_ASSIGN_MODE_ROUND_ROBIN);
});

it('tidak menyentuh setelan koperasi lain', function () {
    $other = deliveryCooperative('koperasi-lain');
    DeliverySetting::create(['cooperative_id' => $other->id, ...deliveryForm(['price_per_km' => 999])]);
    openDeliveryPanel($this->cooperative);

    Livewire::test(ManageDeliverySetting::class)
        ->assertSet('data.price_per_km', 0)
        ->fillForm(deliveryForm())
        ->call('save');

    expect(DeliverySetting::count())->toBe(2)
        ->and((float) DeliverySetting::where('cooperative_id', $other->id)->value('price_per_km'))->toBe(999.0);
});

it('memvalidasi isian', function (string $field, mixed $value, string $rule) {
    openDeliveryPanel($this->cooperative);

    Livewire::test(ManageDeliverySetting::class)
        ->fillForm(deliveryForm([$field => $value]))
        ->call('save')
        ->assertHasFormErrors([$field => $rule]);

    expect(DeliverySetting::count())->toBe(0);
})->with([
    'bagian kurir lebih dari 100' => ['courier_share_percentage', 101, 'max'],
    'harga negatif' => ['price_per_km', -1, 'min'],
    'jarak melebihi kolom' => ['minimum_distance_km', 1000, 'max'],
    'biaya kosong' => ['minimum_fee', null, 'required'],
]);

it('hanya bisa dibaca oleh pengguna tanpa izin ubah', function () {
    DeliverySetting::create(['cooperative_id' => $this->cooperative->id, ...deliveryForm()]);
    $user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => 'ViewAny:DeliverySetting', 'guard_name' => 'web']);
    $role = Role::findOrCreate('pembaca-ongkir', 'web');
    $role->givePermissionTo('ViewAny:DeliverySetting');
    PermissionTeam::syncUserRoles($user, [$role->id]);
    PermissionTeam::activate((int) $this->cooperative->id);
    $user->unsetRelation('roles');

    openDeliveryPanel($this->cooperative, $user);

    Livewire::test(ManageDeliverySetting::class)
        ->assertFormFieldDisabled('price_per_km')
        ->call('save')
        ->assertForbidden();
});
