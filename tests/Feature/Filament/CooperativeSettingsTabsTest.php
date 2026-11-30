<?php

use App\Enums\CooperativeType;
use App\Filament\Navigation\CooperativeSettings;
use App\Filament\Resources\ChartOfAccounts\ChartOfAccountResource;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\MonitoringResults\MonitoringResultResource;
use App\Filament\Resources\SavingTypes\SavingTypeResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

dataset('panel pengelola', [
    'admin KDKMP' => ['admin', CooperativeType::KDKMP],
    'koperasi eksisting' => ['koperasi', CooperativeType::Umum],
]);

function openSettingsPanel(string $panelId, CooperativeType $type): Cooperative
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Pengaturan',
        'slug' => 'koperasi-pengaturan-'.$panelId,
        'status' => 'active',
        'type' => $type,
    ]);

    test()->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel($panelId));
    Filament::setTenant($cooperative, isQuiet: true);

    return $cooperative;
}

it('menyediakan satu menu Pengaturan paling bawah dan menyembunyikan isinya dari sidebar', function (string $panelId, CooperativeType $type) {
    openSettingsPanel($panelId, $type);

    $groups = collect(Filament::getNavigation())->values();
    $labels = $groups->flatMap(fn ($group) => $group->getItems())->map(fn ($item): string => $item->getLabel());
    $last = collect($groups->last()->getItems())->values();

    expect($groups->last()->getLabel())->toBeNull()
        ->and($last)->toHaveCount(1)
        ->and($last[0]->getLabel())->toBe('Pengaturan')
        ->and($last[0]->getUrl())->toContain('/saving-types')
        ->and($last[0]->getExtraAttributes()['data-keywords'])->toContain('Kode Akun', 'Ongkos Kirim')
        ->and($labels)->not->toContain('Jenis Simpanan', 'Kode Akun')
        ->toContain('Data Koperasi', 'Pengguna', 'Catatan Aktivitas');
})->with('panel pengelola');

it('menampilkan satu baris tab di halaman pengaturan', function (string $panelId, CooperativeType $type) {
    $cooperative = openSettingsPanel($panelId, $type);

    $this->withoutVite()
        ->get(SavingTypeResource::getUrl('index', panel: $panelId, tenant: $cooperative))
        ->assertOk()
        ->assertSeeInOrder(['app-settings-title', 'Jenis Simpanan', 'Jenis Pinjaman', 'Kode Akun', 'Pembayaran', 'Alokasi SHU', 'Aturan SHU', 'Ongkos Kirim'], escape: false);

    expect(substr_count(CooperativeSettings::renderTabs([SavingTypeResource::class]), '<nav'))->toBe(1);
})->with('panel pengelola');

it('tidak memasukkan menu yang bukan setelan', function () {
    expect(CooperativeSettings::classes())
        ->not->toContain(CooperativeResource::class, UserResource::class, MonitoringResultResource::class, config('filament-logger.activity_resource'));
});

it('tidak menampilkan tab di halaman lain', function () {
    $cooperative = openSettingsPanel('admin', CooperativeType::KDKMP);

    $this->withoutVite()
        ->get(MemberResource::getUrl('index', panel: 'admin', tenant: $cooperative))
        ->assertOk()
        ->assertDontSee('app-settings-title', escape: false);
});

it('tidak menampilkan tab di panel dinas walau resource-nya sama', function () {
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    $this->withoutVite()
        ->get(ChartOfAccountResource::getUrl('index', panel: 'superadmin'))
        ->assertOk()
        ->assertDontSee('app-settings-title', escape: false);
});

it('hanya memuat isi yang boleh diakses', function () {
    $this->actingAs(User::factory()->create(['cooperative_id' => null, 'affiliation' => null]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    foreach (array_keys(CooperativeSettings::availableTabs(Filament::getPanel('admin'))) as $class) {
        expect($class::canAccess())->toBeTrue($class);
    }
});

it('menyatukan tab dengan tabel hanya di halaman daftar', function () {
    $cooperative = openSettingsPanel('admin', CooperativeType::KDKMP);

    $this->withoutVite()
        ->get(SavingTypeResource::getUrl('index', panel: 'admin', tenant: $cooperative))
        ->assertOk()
        ->assertSee('app-settings-list', escape: false);

    $this->withoutVite()
        ->get(SavingTypeResource::getUrl('create', panel: 'admin', tenant: $cooperative))
        ->assertOk()
        ->assertSee('app-settings-title', escape: false)
        ->assertDontSee('app-settings-list', escape: false);
});
