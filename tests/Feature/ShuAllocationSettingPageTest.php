<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\ShuAllocationSettings\Pages\CreateShuAllocationSetting;
use App\Filament\Resources\ShuAllocationSettings\Pages\EditShuAllocationSetting;
use App\Filament\Resources\ShuAllocationSettings\Pages\ListShuAllocationSettings;
use App\Filament\Resources\ShuAllocationSettings\ShuAllocationSettingResource;
use App\Models\Cooperative;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null, 'slug' => 'koperasi-aturan-'.uniqid(), 'name' => 'Koperasi Aturan',
        'type' => CooperativeType::Umum, 'status' => 'active',
    ]);
    ShuAllocationType::query()->delete();
    $this->types = collect(['jasa_modal', 'jasa_usaha', 'cadangan'])->mapWithKeys(fn (string $code, int $order) => [
        $code => ShuAllocationType::create(['cooperative_id' => null, 'name' => $code, 'code' => $code, 'allocation_type' => 'wajib', 'order' => $order + 1]),
    ]);

    Gate::before(fn (): bool => true);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));

    $this->fill = fn (float $modal, float $usaha, float $cadangan): array => ['allocations' => [
        $this->types['jasa_modal']->id => $modal,
        $this->types['jasa_usaha']->id => $usaha,
        $this->types['cadangan']->id => $cadangan,
    ]];
});

it('membuat aturan beserta semua persentase dalam satu formulir', function (): void {
    Livewire::test(CreateShuAllocationSetting::class)
        ->fillForm(($this->fill)(40, 60, 0))
        ->call('create')
        ->assertHasNoFormErrors();

    $setting = ShuAllocationSetting::query()->sole();

    expect($setting->total_percentage)->toBe(100.0)
        ->and($setting->items()->count())->toBe(2);
});

it('menonaktifkan pos bernilai nol kecuali pos wajib', function (): void {
    $setting = ShuAllocationSetting::create(['cooperative_id' => $this->cooperative->id, 'is_active' => true, 'description' => 'Aturan uji']);
    $setting->syncPercentages(($this->fill)(30, 30, 40)['allocations']);

    Livewire::test(EditShuAllocationSetting::class, ['record' => $setting->getRouteKey()])
        ->fillForm(($this->fill)(100, 0, 0))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($setting->items()->where('is_active', true)->pluck('shu_allocation_type_id')->sort()->values()->all())
        ->toBe([$this->types['jasa_modal']->id, $this->types['jasa_usaha']->id])
        ->and($setting->total_percentage)->toBe(100.0);
});

it('menolak total di atas 100 persen', function (): void {
    Livewire::test(CreateShuAllocationSetting::class)
        ->fillForm(($this->fill)(60, 60, 0))
        ->call('create')
        ->assertNotified('Total persentase melebihi 100%');

    expect(ShuAllocationSetting::query()->count())->toBe(0);
});

it('tidak menghitung item nonaktif ke dalam total', function (): void {
    $setting = ShuAllocationSetting::create(['cooperative_id' => $this->cooperative->id, 'is_active' => true, 'description' => 'Aturan uji']);
    $setting->syncPercentages(($this->fill)(30, 30, 40)['allocations']);
    $setting->items()->where('shu_allocation_type_id', $this->types['cadangan']->id)->update(['is_active' => false]);

    expect($setting->total_percentage)->toBe(60.0);
});

it('langsung membuka formulir bila aturan sudah ada', function (): void {
    $setting = ShuAllocationSetting::create(['cooperative_id' => $this->cooperative->id, 'is_active' => true, 'description' => 'Aturan uji']);

    Livewire::test(ListShuAllocationSettings::class)
        ->assertRedirect(ShuAllocationSettingResource::getUrl('edit', ['record' => $setting]));
});

it('tetap menampilkan menu samping Pengaturan di halaman formulir', function (): void {
    $setting = ShuAllocationSetting::create(['cooperative_id' => $this->cooperative->id, 'is_active' => true, 'description' => 'Aturan uji']);

    expect(Livewire::test(EditShuAllocationSetting::class, ['record' => $setting->getRouteKey()])->instance()->getSubNavigation())->not->toBeEmpty()
        ->and(Livewire::test(CreateShuAllocationSetting::class)->instance()->getSubNavigation())->not->toBeEmpty();
});
