<?php

use App\Enums\CooperativeType;
use App\Filament\Clusters\Pengaturan\PengaturanCluster;
use App\Filament\Navigation\CooperativeSettings;
use App\Filament\Resources\ChartOfAccounts\ChartOfAccountResource;
use App\Filament\Resources\ChartOfAccounts\Pages\EditChartOfAccount;
use App\Filament\Resources\ChartOfAccounts\Pages\ListChartOfAccounts;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Loans\Pages\ListLoans;
use App\Filament\Resources\LoanTypes\LoanTypeResource;
use App\Filament\Resources\LoanTypes\Pages\ListLoanTypes;
use App\Filament\Resources\PaymentMethods\Pages\ListPaymentMethods;
use App\Filament\Resources\SavingTypes\Pages\ListSavingTypes;
use App\Filament\Resources\SavingTypes\SavingTypeResource;
use App\Filament\Resources\ShuAllocationSettings\Pages\ListShuAllocationSettings;
use App\Filament\Resources\ShuAllocationTypes\ShuAllocationTypeResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\SavingType;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingStep;

uses(RefreshDatabase::class);

dataset('panel pengelola', [
    'admin KDKMP' => ['admin', CooperativeType::KDKMP],
    'koperasi eksisting' => ['koperasi', CooperativeType::Umum],
]);

dataset('panel dinas', ['superadmin', 'superadmin-umum']);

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
    $cooperative = openSettingsPanel($panelId, $type);

    $groups = collect(Filament::getNavigation())->values();
    $items = $groups->flatMap(fn ($group) => $group->getItems());
    $labels = $items->map(fn ($item): string => $item->getLabel());
    $last = collect($groups->last()->getItems())->values();

    expect($groups->last()->getLabel())->toBeNull()
        ->and($last)->toHaveCount(1)
        ->and($last[0]->getLabel())->toBe('Pengaturan')
        ->and($last[0]->getUrl())->toBe(PengaturanCluster::getUrl(panel: $panelId, tenant: $cooperative))
        ->and($last[0]->getExtraAttributes()['data-keywords'])->toContain('Kode Akun', 'Ongkos Kirim')
        ->and($items->filter(fn ($item): bool => $item->getLabel() === 'Pengaturan' && $item->isVisible()))->toHaveCount(1)
        ->and($labels)->not->toContain('Jenis Simpanan', 'Kode Akun')
        ->toContain('Data Koperasi', 'Pengguna', 'Catatan Aktivitas');
})->with('panel pengelola');

it('membuka isi pertama saat menu Pengaturan diklik', function (string $panelId, CooperativeType $type) {
    $cooperative = openSettingsPanel($panelId, $type);

    $this->withoutVite()
        ->get(PengaturanCluster::getUrl(panel: $panelId, tenant: $cooperative))
        ->assertRedirect(SavingTypeResource::getUrl('index', panel: $panelId, tenant: $cooperative));
})->with('panel pengelola');

it('menampilkan menu samping berkelompok di halaman pengaturan', function (string $panelId, CooperativeType $type) {
    $cooperative = openSettingsPanel($panelId, $type);

    $this->withoutVite()
        ->get(SavingTypeResource::getUrl('index', panel: $panelId, tenant: $cooperative))
        ->assertOk()
        ->assertSee('fi-page-sub-navigation-sidebar', escape: false)
        ->assertSeeInOrder([
            'fi-page-sub-navigation-sidebar',
            'Simpan Pinjam', 'Jenis Simpanan', 'Jenis Pinjaman',
            'Keuangan', 'Metode Pembayaran', 'Kode Akun', 'Alokasi SHU', 'Aturan SHU',
            'Toko', 'Ongkos Kirim',
        ], escape: false);
})->with('panel pengelola');

it('membuka setiap halaman pengaturan', function (string $panelId, CooperativeType $type) {
    $cooperative = openSettingsPanel($panelId, $type);

    foreach (CooperativeSettings::classes() as $resource) {
        $url = $resource::getUrl('index', panel: $panelId, tenant: $cooperative);

        expect($url)->toContain('/configuration/');
        $this->withoutVite()->get($url)->assertOk();
    }
})->with('panel pengelola');

it('mendaftarkan semua isi Pengaturan ke cluster', function () {
    expect(Filament::getPanel('admin')->getClusteredComponents(PengaturanCluster::class))
        ->toEqualCanonicalizing(CooperativeSettings::classes());
});

it('tidak memasukkan menu yang bukan setelan', function () {
    expect(CooperativeSettings::classes())
        ->not->toContain(CooperativeResource::class, UserResource::class, config('filament-logger.activity_resource'));
});

it('menaruh Kode Akun dan Alokasi SHU di menu Pengaturan panel dinas', function (string $panelId) {
    $this->actingAs(User::factory()->ops()->create());
    Filament::setCurrentPanel(Filament::getPanel($panelId));

    $masterData = collect(Filament::getNavigation())->first(fn ($group): bool => $group->getLabel() === 'Master Data');

    expect(collect($masterData->getItems())->map(fn ($item): string => $item->getLabel()))->toContain('Pengaturan');

    $this->withoutVite()
        ->get(ChartOfAccountResource::getUrl('index', panel: $panelId))
        ->assertOk()
        ->assertSeeInOrder(['fi-page-sub-navigation-sidebar', 'Kode Akun'], escape: false);

    // Panel dinas memakai nama bawaan resource, bukan susunan panel koperasi.
    expect(ShuAllocationTypeResource::getNavigationLabel())->toBe('Data Alokasi SHU');
})->with('panel dinas');

it('hanya memuat isi yang boleh diakses', function () {
    $this->actingAs(User::factory()->create(['cooperative_id' => null, 'affiliation' => null]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    foreach (array_keys(CooperativeSettings::availableItems(Filament::getPanel('admin'))) as $class) {
        expect($class::canAccess())->toBeTrue($class);
    }
});

it('menyesuaikan rute panduan lama ke rute cluster tanpa mengubah isi lain', function () {
    $step = OnboardingStep::query()->where('key', 'kenali-kode-akun')->firstOrFail();
    $panel = $step->flow->panel_id;
    $new = "filament.{$panel}.configuration.resources.chart-of-accounts.index";
    $old = "filament.{$panel}.resources.chart-of-accounts.index";

    expect($step->tour_steps[0]['route'])->toBe($new);

    $stops = $step->tour_steps;
    $stops[0]['route'] = $old;
    $step->update(['tour_steps' => $stops, 'cta_route' => $old, 'title' => ['id' => 'Judul buatan Dinas']]);

    $members = OnboardingStep::query()->where('key', 'anggota-pertama')->firstOrFail();
    $membersRoute = $members->cta_route;

    (require database_path('migrations/2026_12_01_195002_move_settings_routes_to_cluster_in_onboarding_steps.php'))->up();

    expect($step->refresh()->tour_steps[0]['route'])->toBe($new)
        ->and($step->cta_route)->toBe($new)
        ->and($step->title)->toBe(['id' => 'Judul buatan Dinas'])
        ->and($members->refresh()->cta_route)->toBe($membersRoute);
});

it('menyimpan hanya nama rute panduan yang terdaftar', function () {
    $routes = OnboardingStep::query()->get()
        ->flatMap(fn (OnboardingStep $step): array => [$step->cta_route, ...array_column($step->tour_steps ?? [], 'route')])
        ->filter()
        ->unique();

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        expect(Route::has($route))->toBeTrue($route);
    }
});

it('menautkan halaman Pengajuan Pinjaman ke pengaturan jenis pinjaman', function (string $panelId, CooperativeType $type) {
    $cooperative = openSettingsPanel($panelId, $type);

    Livewire::test(ListLoans::class)
        ->assertActionVisible('manageLoanTypes')
        ->assertActionHasUrl('manageLoanTypes', LoanTypeResource::getUrl('index', panel: $panelId, tenant: $cooperative));
})->with('panel pengelola');

it('memberi ikon pada setiap menu Pengaturan, bukan titik', function (string $panelId, CooperativeType $type) {
    openSettingsPanel($panelId, $type);

    foreach (CooperativeSettings::classes() as $resource) {
        expect($resource::getNavigationIcon())->toBe(CooperativeSettings::icons()[$resource]);
    }

    expect(array_keys(CooperativeSettings::icons()))->toEqualCanonicalizing(CooperativeSettings::classes())
        ->and(array_unique(array_map(fn ($icon): string => $icon->value, CooperativeSettings::icons())))->toHaveCount(count(CooperativeSettings::classes()));
})->with('panel pengelola');

it('tidak menyediakan aksi massal pada tabel pengaturan', function (string $panelId, CooperativeType $type) {
    openSettingsPanel($panelId, $type);

    $pages = [
        ListSavingTypes::class,
        ListLoanTypes::class,
        ListPaymentMethods::class,
        ListChartOfAccounts::class,
        ListShuAllocationSettings::class,
    ];

    foreach ($pages as $page) {
        expect(Livewire::test($page)->instance()->getTable()->getBulkActions())->toBeEmpty($page);
    }
})->with('panel pengelola');

it('menggabungkan ketentuan jenis simpanan ke satu kolom agar tabel muat', function (string $panelId, CooperativeType $type) {
    $cooperative = openSettingsPanel($panelId, $type);
    $savingType = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Wajib',
        'code' => 'simpanan-wajib',
        'minimum_amount' => 25000,
        'is_mandatory' => true,
        'is_withdrawable' => false,
        'is_auto_generate_monthly' => true,
        'monthly_due_date' => 10,
        'is_active' => true,
    ]);

    Livewire::test(ListSavingTypes::class)
        ->assertCanSeeTableRecords([$savingType])
        ->assertTableColumnExists('rules')
        ->assertTableColumnStateSet('rules', ['Wajib', 'Tidak bisa ditarik', 'Tagihan otomatis tgl 10'], $savingType)
        ->assertTableColumnDoesNotExist('is_mandatory')
        ->assertTableColumnDoesNotExist('is_withdrawable')
        ->assertTableColumnDoesNotExist('is_auto_generate_monthly');
})->with('panel pengelola');

it('hanya mengizinkan hapus akun yang tidak terkunci, bukan global, dan tanpa sub-akun', function () {
    $cooperative = openSettingsPanel('admin', CooperativeType::KDKMP);

    $make = fn (string $code, array $extra = []): ChartOfAccount => ChartOfAccount::create([
        'cooperative_id' => $cooperative->id,
        'code' => $code,
        'name' => "Akun {$code}",
        'account_type' => 'asset',
        'category' => 'Aset Lancar',
        'normal_balance' => 'debit',
        'is_active' => true,
        ...$extra,
    ]);

    $free = $make('9101');
    $locked = $make('9102', ['is_locked' => true]);
    $parent = $make('9103');
    $make('9104', ['parent_id' => $parent->id]);
    $global = $make('9105', ['cooperative_id' => null]);

    Gate::before(fn (): bool => true);

    foreach ([[$free, true], [$locked, false], [$parent, false], [$global, false]] as [$account, $visible]) {
        $component = Livewire::test(EditChartOfAccount::class, ['record' => $account->getKey()]);

        $visible
            ? $component->assertActionVisible(TestAction::make('delete'))
            : $component->assertActionHidden(TestAction::make('delete'));
    }
});
