<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Product;
use App\Models\ProductFavorite;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function makeFavoriteTestProduct(Cooperative $cooperative, Store $store, string $name, array $overrides = []): Product
{
    return Product::create(array_merge([
        'cooperative_id' => $cooperative->id,
        'store_id' => $store->id,
        'name' => $name,
        'slug' => str($name)->slug()->append('-'.uniqid())->toString(),
        'sku' => strtoupper(uniqid('FAV')),
        'unit' => 'pcs',
        'type' => 'grocery',
        'purchase_price' => 1000,
        'selling_price' => 2000,
        'stock_quantity' => 10,
        'is_active' => true,
    ], $overrides));
}

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-favorit-'.uniqid(),
        'name' => 'Koperasi Favorit',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    // Pelanggan umum (bukan anggota) harus tetap bisa menyimpan favorit.
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    $this->store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Favorit',
        'slug' => 'toko-favorit-'.uniqid(),
    ]);

    $this->product = makeFavoriteTestProduct($this->cooperative, $this->store, 'Beras Favorit');
});

it('menambahkan produk ke favorit', function () {
    $this->actingAs($this->user)
        ->postJson('/api/favorites', ['product_id' => $this->product->id])
        ->assertCreated()
        ->assertJsonPath('data.product_id', $this->product->id)
        ->assertJsonPath('data.is_favorited', true);

    expect(ProductFavorite::where('user_id', $this->user->id)->where('product_id', $this->product->id)->count())->toBe(1);
});

it('idempoten saat produk yang sama difavoritkan dua kali', function () {
    $this->actingAs($this->user)->postJson('/api/favorites', ['product_id' => $this->product->id])->assertCreated();
    $this->actingAs($this->user)->postJson('/api/favorites', ['product_id' => $this->product->id])->assertOk();

    expect(ProductFavorite::where('user_id', $this->user->id)->count())->toBe(1);
});

it('menolak produk yang tidak ada, nonaktif, atau milik koperasi lain', function () {
    $other = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-lain-'.uniqid(),
        'name' => 'Koperasi Lain',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);
    $otherStore = Store::create(['cooperative_id' => $other->id, 'name' => 'Toko Lain', 'slug' => 'toko-lain-'.uniqid()]);
    $foreign = makeFavoriteTestProduct($other, $otherStore, 'Produk Lain');
    $inactive = makeFavoriteTestProduct($this->cooperative, $this->store, 'Produk Nonaktif', ['is_active' => false]);

    foreach ([999999, $foreign->id, $inactive->id] as $productId) {
        $this->actingAs($this->user)
            ->postJson('/api/favorites', ['product_id' => $productId])
            ->assertNotFound();
    }

    expect(ProductFavorite::count())->toBe(0);
});

it('memvalidasi product_id', function () {
    $this->actingAs($this->user)
        ->postJson('/api/favorites', [])
        ->assertUnprocessable();
});

it('menghapus produk dari favorit dan aman dipanggil ulang', function () {
    ProductFavorite::create(['user_id' => $this->user->id, 'product_id' => $this->product->id]);

    $this->actingAs($this->user)
        ->deleteJson('/api/favorites/'.$this->product->id)
        ->assertOk()
        ->assertJsonPath('data.is_favorited', false);

    $this->actingAs($this->user)
        ->deleteJson('/api/favorites/'.$this->product->id)
        ->assertOk();

    expect(ProductFavorite::count())->toBe(0);
});

it('hanya menghapus favorit milik akun sendiri', function () {
    $another = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    ProductFavorite::create(['user_id' => $another->id, 'product_id' => $this->product->id]);

    $this->actingAs($this->user)->deleteJson('/api/favorites/'.$this->product->id)->assertOk();

    expect(ProductFavorite::where('user_id', $another->id)->count())->toBe(1);
});

it('menampilkan daftar favorit milik akun sendiri saja, terbaru lebih dulu', function () {
    $second = makeFavoriteTestProduct($this->cooperative, $this->store, 'Gula Favorit');
    $notFavorited = makeFavoriteTestProduct($this->cooperative, $this->store, 'Minyak Biasa');
    $another = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    (new ProductFavorite)->forceFill(['user_id' => $this->user->id, 'product_id' => $this->product->id, 'created_at' => now()->subMinute()])->save();
    (new ProductFavorite)->forceFill(['user_id' => $this->user->id, 'product_id' => $second->id, 'created_at' => now()])->save();
    ProductFavorite::create(['user_id' => $another->id, 'product_id' => $notFavorited->id]);

    $response = $this->actingAs($this->user)->getJson('/api/favorites')
        ->assertOk()
        ->assertJsonPath('meta.pagination.total', 2);

    expect(collect($response->json('data.products'))->pluck('id')->all())
        ->toBe([$second->id, $this->product->id]);
});

it('tidak menampilkan favorit yang produknya sudah nonaktif', function () {
    ProductFavorite::create(['user_id' => $this->user->id, 'product_id' => $this->product->id]);
    $this->product->update(['is_active' => false]);

    $this->actingAs($this->user)->getJson('/api/favorites')
        ->assertOk()
        ->assertJsonPath('meta.pagination.total', 0);
});

it('menandai is_favorited pada daftar dan detail produk', function () {
    $other = makeFavoriteTestProduct($this->cooperative, $this->store, 'Tepung Biasa');
    ProductFavorite::create(['user_id' => $this->user->id, 'product_id' => $this->product->id]);

    $list = $this->actingAs($this->user)->getJson('/api/products')->assertOk();
    $flags = collect($list->json('data.products'))->pluck('is_favorited', 'id');

    expect($flags[$this->product->id])->toBeTrue()
        ->and($flags[$other->id])->toBeFalse();

    $this->actingAs($this->user)->getJson('/api/products/'.$this->product->id)
        ->assertOk()
        ->assertJsonPath('data.is_favorited', true);

    $this->actingAs($this->user)->getJson('/api/products/'.$other->id)
        ->assertOk()
        ->assertJsonPath('data.is_favorited', false);
});

it('menolak akses tanpa login', function () {
    $this->getJson('/api/favorites')->assertUnauthorized();
    $this->postJson('/api/favorites', ['product_id' => $this->product->id])->assertUnauthorized();
});
