<?php

use App\Enums\CooperativeType;
use App\Filament\Navigation\CooperativeHubs;
use App\Filament\Pages\BookkeepingHub;
use App\Filament\Pages\FinancialReportsHub;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\Members\MemberResource;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

dataset('panel pengelola kartu', [
    'admin KDKMP' => ['admin', CooperativeType::KDKMP],
    'koperasi eksisting' => ['koperasi', CooperativeType::Umum],
]);

function openHubPanel(string $panelId, CooperativeType $type): Cooperative
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Kartu',
        'slug' => 'koperasi-kartu-'.$panelId,
        'status' => 'active',
        'type' => $type,
    ]);

    test()->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel($panelId));
    Filament::setTenant($cooperative, isQuiet: true);

    return $cooperative;
}

it('mengganti dua grup dengan dua menu sebelum grup Administrasi', function (string $panelId, CooperativeType $type) {
    openHubPanel($panelId, $type);

    $groups = collect(Filament::getNavigation())->values();
    $groupLabels = $groups->map(fn ($group) => $group->getLabel());
    $administrasi = $groupLabels->search('Administrasi');
    $hubs = collect($groups[$administrasi - 1]->getItems())->values();
    $allItems = $groups->flatMap(fn ($group) => $group->getItems())->map(fn ($item): string => $item->getLabel());

    expect($groupLabels)->not->toContain('Pembukuan', 'Laporan Keuangan')
        ->and($hubs->map(fn ($item): string => $item->getLabel())->all())->toBe(['Pembukuan', 'Laporan Keuangan'])
        ->and($hubs[1]->getExtraAttributes()['data-keywords'])->toContain('Neraca Saldo', 'Laporan Arus Kas')
        ->and($allItems)->not->toContain('Jurnal', 'Buku Besar', 'Neraca Saldo', 'Periode SHU');
})->with('panel pengelola kartu');

it('menampilkan kartu yang menaut ke tiap halaman', function (string $panelId, CooperativeType $type) {
    $cooperative = openHubPanel($panelId, $type);

    foreach ([BookkeepingHub::class, FinancialReportsHub::class] as $hub) {
        $response = $this->withoutVite()
            ->get($hub::getUrl(panel: $panelId, tenant: $cooperative))
            ->assertOk();

        foreach (CooperativeHubs::all()[$hub]['cards'] as $class => $card) {
            $response->assertSee($card['label'])->assertSee('href="'.$class::getNavigationUrl().'"', escape: false);
        }
    }
})->with('panel pengelola kartu');

it('mengawali remah roti halaman kartu dengan halaman kartunya', function (string $panelId, CooperativeType $type) {
    $cooperative = openHubPanel($panelId, $type);

    foreach (CooperativeHubs::all() as $hub => $spec) {
        $hubUrl = $hub::getUrl(panel: $panelId, tenant: $cooperative);

        foreach (array_keys($spec['cards']) as $class) {
            $this->withoutVite()
                ->get($class::getNavigationUrl())
                ->assertOk()
                ->assertSeeInOrder(['fi-breadcrumbs', 'href="'.$hubUrl.'"', $spec['label']], escape: false)
                ->assertDontSee('Kembali ke '.$spec['label']);
        }
    }
})->with('panel pengelola kartu');

it('tidak menambah remah roti di halaman yang bukan dari kartu', function () {
    openHubPanel('admin', CooperativeType::KDKMP);

    expect(CooperativeHubs::breadcrumb(MemberResource::class))->toBe([])
        ->and(CooperativeHubs::breadcrumb(JournalEntryResource::class))->toHaveCount(1);
});

it('tidak membuka halaman kartu di panel dinas', function () {
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    expect(BookkeepingHub::canAccess())->toBeFalse()
        ->and(FinancialReportsHub::canAccess())->toBeFalse();
});

it('hanya menampilkan kartu yang boleh diakses', function () {
    $this->actingAs(User::factory()->create(['cooperative_id' => null, 'affiliation' => null]));
    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    foreach (array_keys(CooperativeHubs::availableCards($panel, BookkeepingHub::class)) as $class) {
        expect($class::canAccess())->toBeTrue($class);
    }
});
