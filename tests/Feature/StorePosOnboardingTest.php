<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Filament\Navigation\CooperativeMenu;
use App\Models\Cooperative;
use App\Models\User;
use App\Onboarding\CooperativeOnboarding;
use Database\Seeders\MemberSavingsOnboardingSeeder;
use Database\Seeders\StorePosOnboardingSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Wallacemartinss\FilamentOnboarding\Facades\Onboarding;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingFlow;
use Wallacemartinss\FilamentOnboarding\States\FlowState;

function storeJourney(User $user, Cooperative $cooperative): FlowState
{
    return Onboarding::for($user, $cooperative)
        ->flow(StorePosOnboardingSeeder::flowKey('koperasi'), 'koperasi');
}

/**
 * @param  array<string, mixed>  $attributes
 */
function insertStoreRow(string $table, Cooperative $cooperative, array $attributes = []): void
{
    DB::table($table)->insert([
        'cooperative_id' => $cooperative->id,
        'created_at' => now(),
        'updated_at' => now(),
        ...$attributes,
    ]);
}

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Toko',
        'slug' => 'koperasi-toko-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
});

it('memasang panduan toko dan kasir setelah simpanan di tiap panel', function (): void {
    foreach (CooperativeMenu::PANELS as $panelId) {
        $store = OnboardingFlow::query()->withCount('steps')->where('key', StorePosOnboardingSeeder::flowKey($panelId))->first();
        $savings = OnboardingFlow::query()->where('key', MemberSavingsOnboardingSeeder::flowKey($panelId))->first();

        expect($store)->not->toBeNull()
            ->and($store->panel_id)->toBe($panelId)
            ->and($store->steps_count)->toBe(7)
            ->and($store->sort_order)->toBeGreaterThan($savings->sort_order);
    }
});

it('memulai dari nol untuk koperasi tanpa toko', function (): void {
    $flow = storeJourney($this->user, $this->cooperative);

    expect($flow->total())->toBe(7)
        ->and($flow->completedCount())->toBe(0);
});

it('menyelesaikan langkah toko dari data koperasi yang relevan saja', function (string $step, Closure $notYet, Closure $done): void {
    $notYet($this->cooperative);
    expect(storeJourney($this->user, $this->cooperative)->step($step)->isCompleted())->toBeFalse();

    $done($this->cooperative);
    expect(storeJourney($this->user, $this->cooperative)->step($step)->isCompleted())->toBeTrue();
})->with([
    'toko' => [
        'data-toko',
        fn (Cooperative $cooperative) => null,
        fn (Cooperative $cooperative) => insertStoreRow('stores', $cooperative, ['name' => 'Toko Desa', 'slug' => 'toko-desa-'.uniqid()]),
    ],
    'kategori' => [
        'kategori-produk',
        fn (Cooperative $cooperative) => null,
        fn (Cooperative $cooperative) => insertStoreRow('product_categories', $cooperative, ['name' => 'Sembako', 'slug' => 'sembako-'.uniqid()]),
    ],
    'produk aktif, bukan nonaktif' => [
        'produk-pertama',
        fn (Cooperative $cooperative) => insertStoreRow('products', $cooperative, ['store_id' => 1, 'name' => 'Beras Lama', 'slug' => 'beras-lama-'.uniqid(), 'is_active' => false]),
        fn (Cooperative $cooperative) => insertStoreRow('products', $cooperative, ['store_id' => 1, 'name' => 'Beras', 'slug' => 'beras-'.uniqid(), 'is_active' => true]),
    ],
    'stok masuk, bukan stok keluar' => [
        'stok-masuk',
        fn (Cooperative $cooperative) => insertStoreRow('inventories', $cooperative, ['store_id' => 1, 'reference_number' => 'OUT-'.uniqid(), 'source' => 'manual', 'type' => 'out']),
        fn (Cooperative $cooperative) => insertStoreRow('inventories', $cooperative, ['store_id' => 1, 'reference_number' => 'IN-'.uniqid(), 'source' => 'manual', 'type' => 'in']),
    ],
    'penjualan selesai, bukan dibatalkan' => [
        'penjualan-kasir',
        fn (Cooperative $cooperative) => insertStoreRow('pos_transactions', $cooperative, ['transaction_number' => 'POS-'.uniqid(), 'store_id' => 1, 'cashier_id' => 1, 'payment_method_id' => 1, 'transaction_date' => '2026-11-30', 'status' => 'cancelled']),
        fn (Cooperative $cooperative) => insertStoreRow('pos_transactions', $cooperative, ['transaction_number' => 'POS-'.uniqid(), 'store_id' => 1, 'cashier_id' => 1, 'payment_method_id' => 1, 'transaction_date' => '2026-11-30', 'status' => 'completed']),
    ],
    'ongkir aktif' => [
        'ongkos-kirim',
        fn (Cooperative $cooperative) => insertStoreRow('delivery_settings', $cooperative, ['is_active' => false]),
        fn (Cooperative $cooperative) => DB::table('delivery_settings')->where('cooperative_id', $cooperative->id)->update(['is_active' => true]),
    ],
]);

it('mengarahkan langkah kasir dan tur pesanan ke halaman panel yang benar', function (): void {
    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative);

    $flow = storeJourney($this->user, $this->cooperative);
    $stops = $flow->step('kenali-pesanan-online')->tour();

    expect($flow->step('penjualan-kasir')->url())
        ->toBe(route('filament.koperasi.pages.pos', ['tenant' => $this->cooperative->slug]))
        ->and($stops)->toHaveCount(2)
        ->and(array_column($stops, 'selector'))->each->not->toBeEmpty()
        ->and(array_column($stops, 'url'))->each->toBe(
            route('filament.koperasi.resources.orders.index', ['tenant' => $this->cooperative->slug]),
        );
});

it('tidak memasang launcher, tur, dan sambutan di halaman kasir', function (string $path, bool $isShown): void {
    $this->app->instance('request', Request::create($path));
    $plugin = CooperativeOnboarding::forCooperativePanel();

    expect($plugin->hasLauncher())->toBe($isShown)
        ->and($plugin->hasTours())->toBe($isShown)
        ->and($plugin->hasWelcome())->toBe($isShown);
})->with([
    'kasir' => ['/koperasi/koperasi-toko/pos', false],
    'dashboard' => ['/koperasi/koperasi-toko', true],
    'produk' => ['/koperasi/koperasi-toko/products', true],
]);
