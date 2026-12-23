<?php

use App\Enums\CooperativeType;
use App\Filament\Navigation\CooperativeHubs;
use App\Filament\Navigation\CooperativeMenu;
use App\Filament\Navigation\CooperativeSettings;
use App\Filament\Pages\Dashboard;
use App\Livewire\Actions\Logout;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Menu panel untuk pengguna ops (melihat semua menu).
 *
 * @return array<int, NavigationGroup>
 */
function menuFor(string $panelId, ?CooperativeType $type = null): array
{
    test()->actingAs(User::factory()->ops()->create());

    Filament::setCurrentPanel(Filament::getPanel($panelId));

    if ($type !== null) {
        Filament::setTenant(Cooperative::create([
            'name' => 'Koperasi Menu',
            'slug' => 'koperasi-menu-'.$panelId,
            'status' => 'active',
            'type' => $type,
        ]), isQuiet: true);
    }

    return array_values(Filament::getNavigation());
}

test('every menu entry points to an existing resource or page', function () {
    $classes = [
        ...array_keys(CooperativeMenu::pinned()),
        ...collect(CooperativeMenu::items())->flatMap(fn (array $items): array => array_keys($items))->all(),
        ...CooperativeSettings::classes(),
        ...CooperativeHubs::cardClasses(),
    ];

    foreach ($classes as $class) {
        expect(class_exists($class))->toBeTrue($class);
    }

    expect($classes)->toHaveCount(count(array_unique($classes)));
});

test('cooperative panels group every menu by task', function (string $panelId, CooperativeType $type) {
    $groups = collect(menuFor($panelId, $type));

    $labels = $groups->map(fn (NavigationGroup $group): ?string => $group->getLabel())->filter()->values()->all();
    $expected = collect(CooperativeMenu::groups())->map(fn (NavigationGroup $group): string => $group->getLabel())->all();

    // Setiap menu masuk ke salah satu grup usulan, tidak ada grup bawaan yang tersisa.
    expect($labels)->toBe($expected);

    $names = $groups->flatMap(fn (NavigationGroup $group) => $group->getItems())
        ->map(fn ($item): string => $item->getLabel())
        ->values();

    // Satu-satunya nama ganda yang dulu ada ("Laporan Transaksi") sudah dibedakan.
    expect($names->duplicates()->values()->all())->toBe([])
        ->and($names)->toContain('Transaksi Simpanan', 'Pembayaran Angsuran', 'Penjualan Kasir', 'Transaksi Tabungan');

    foreach ($groups->filter(fn (NavigationGroup $group): bool => filled($group->getLabel())) as $group) {
        foreach ($group->getItems() as $item) {
            expect($item->getIcon())->toBeNull("ikon ganda pada {$item->getLabel()}");
        }
    }
})->with([
    'admin KDKMP' => ['admin', CooperativeType::KDKMP],
    'koperasi umum' => ['koperasi', CooperativeType::Umum],
]);

test('cooperative panels call the dashboard "Dashboard", like the dinas panels', function (string $panelId, CooperativeType $type) {
    $names = collect(menuFor($panelId, $type))
        ->flatMap(fn (NavigationGroup $group) => $group->getItems())
        ->map(fn ($item): string => $item->getLabel());

    app()->setLocale('id');

    expect($names)->toContain('Dashboard')
        ->not->toContain('Dasbor')
        ->and((new Dashboard)->getTitle())->toBe('Dashboard')
        ->and(__('filament-panels::pages/dashboard.title'))->toBe('Dashboard');
})->with([
    'admin KDKMP' => ['admin', CooperativeType::KDKMP],
    'koperasi umum' => ['koperasi', CooperativeType::Umum],
]);

test('dinas panels keep their own group names', function () {
    $labels = collect(menuFor('superadmin'))->map(fn (NavigationGroup $group): ?string => $group->getLabel());

    expect($labels)->toContain('Master Data', 'Manajemen Pengguna')
        ->not->toContain('Pengaturan', 'Anggota');
});

test('dinas panel orders its menu by daily work', function () {
    $menu = collect(menuFor('superadmin'))->mapWithKeys(fn (NavigationGroup $group): array => [
        $group->getLabel() ?? '' => collect($group->getItems())->map(fn ($item): string => $item->getLabel())->values()->all(),
    ]);

    expect($menu->keys()->all())->toBe(['', 'Manajemen Koperasi', 'Manajemen Pengguna', 'Konten & Edukasi', 'Master Data', 'Data Wilayah', 'Log & Aktivitas'])
        ->and($menu[''])->toBe(['Dashboard', 'Koperasi Teraktif', 'Peta Lokasi'])
        ->and($menu['Manajemen Koperasi'])->toBe(['Data Koperasi', 'Verifikasi Tindak Lanjut', 'Rapat Anggota (RAT)'])
        ->and($menu['Manajemen Pengguna'])->toBe(['Data Pengguna', 'Verifikasi Admin Koperasi'])
        ->and($menu['Konten & Edukasi'])->toBe(['Artikel & Berita', 'Pusat Edukasi Kurir'])
        ->and($menu['Master Data'])->toBe(['Periode Pelaporan', 'Jenis Dokumen KDKMP', 'Jenis Tabungan', 'Pengaturan']);
});

test('dinas panels link the public home page from the user menu', function (string $panelId) {
    menuFor($panelId);

    expect(collect(Filament::getNavigation())->flatMap(fn (NavigationGroup $group) => $group->getItems())->map(fn ($item): string => $item->getLabel()))
        ->not->toContain('Halaman Beranda')
        ->and(Filament::getPanel($panelId)->getUserMenuItems())->toHaveKey('home');
})->with(['superadmin', 'superadmin-umum']);

it('menamai grup pengelolaan data koperasi Administrasi, bukan Koperasi', function (string $panelId, CooperativeType $type) {
    $groups = collect(menuFor($panelId, $type));
    $administrasi = $groups->first(fn (NavigationGroup $group): bool => $group->getLabel() === 'Administrasi');

    expect($groups->map(fn (NavigationGroup $group): ?string => $group->getLabel())->all())->not->toContain('Koperasi')
        ->and(collect($administrasi->getItems())->map(fn ($item): string => $item->getLabel())->all())
        ->toContain('Data Koperasi', 'Pengguna', 'Catatan Aktivitas');
})->with([
    'admin KDKMP' => ['admin', CooperativeType::KDKMP],
    'koperasi umum' => ['koperasi', CooperativeType::Umum],
]);

test('every panel logo leads to the public home page, without a sidebar entry', function (string $panelId, ?CooperativeType $type) {
    $names = collect(menuFor($panelId, $type))
        ->flatMap(fn (NavigationGroup $group) => $group->getItems())
        ->map(fn ($item): string => $item->getLabel());

    $homeUrl = Logout::homeUrlWithTrailingSlash();

    expect($names)->not->toContain('Halaman Beranda')
        ->and(Filament::getHomeUrl())->toBe($homeUrl)
        ->and(Filament::getCurrentPanel()->getSpaUrlExceptions())->toContain($homeUrl);
})->with([
    'admin' => ['admin', CooperativeType::KDKMP],
    'koperasi' => ['koperasi', CooperativeType::Umum],
    'ops' => ['ops', null],
    'pimpinan' => ['pimpinan', null],
    'superadmin' => ['superadmin', null],
    'superadmin-umum' => ['superadmin-umum', null],
]);
