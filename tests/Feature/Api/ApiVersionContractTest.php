<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Models\Article;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\Route;

it('mendaftarkan route kanonik di /api/v1 dan alias legacy di /api', function () {
    expect(Route::has('api.v1.cart.index'))->toBeTrue()
        ->and(Route::has('cart.index'))->toBeTrue();

    $v1Uri = collect(Route::getRoutes())
        ->first(fn ($route) => $route->getName() === 'api.v1.cart.index')
        ?->uri();

    $legacyUri = collect(Route::getRoutes())
        ->first(fn ($route) => $route->getName() === 'cart.index')
        ?->uri();

    expect($v1Uri)->toBe('api/v1/cart')
        ->and($legacyUri)->toBe('api/cart');
});

it('mengembalikan envelope artikel yang sama di /api/v1 dan /api legacy', function () {
    $author = User::factory()->create();

    Article::create([
        'author_id' => $author->id,
        'title' => 'Artikel V1',
        'content' => '<p>Konten uji versi API.</p>',
        'category' => 'Berita',
        'views' => 0,
        'is_published' => true,
        'is_featured' => false,
        'published_at' => now(),
    ]);

    $legacy = $this->getJson('/api/articles');
    $v1 = $this->getJson('/api/v1/articles');

    $legacy->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['success', 'message', 'data', 'meta', 'links']);

    $v1->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['success', 'message', 'data', 'meta', 'links']);

    expect($legacy->json('data.articles.0.title'))->toBe($v1->json('data.articles.0.title'));
});

it('mewajibkan Idempotency-Key pada deposit di /api/v1', function () {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-v1-idem-'.uniqid(),
        'name' => 'Koperasi V1 Idem',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'full_name' => 'Anggota V1',
        'member_number' => 'M-V1-001',
        'membership_status' => 'active',
        'phone' => '081234567891',
    ]);

    $response = $this->actingAs($user)
        ->postJson('/api/v1/savings/deposit', [
            'amount' => 10000,
        ]);

    assertApiFailure($response, 422, 'idempotency_key_required');
});

it('tetap mengizinkan deposit tanpa Idempotency-Key di /api legacy', function () {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-legacy-idem-'.uniqid(),
        'name' => 'Koperasi Legacy Idem',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'full_name' => 'Anggota Legacy',
        'member_number' => 'M-LEG-001',
        'membership_status' => 'active',
        'phone' => '081234567892',
    ]);

    $response = $this->actingAs($user)
        ->postJson('/api/savings/deposit', [
            'amount' => 10000,
        ]);

    expect($response->json('code'))->not->toBe('idempotency_key_required');
});

it('tidak menduplikasi webhook BTN ke /api/v1', function () {
    $btnRoutes = collect(Route::getRoutes())
        ->filter(fn ($route) => str_contains($route->uri(), 'snap/v1/transfer-va/payment'));

    expect($btnRoutes)->toHaveCount(1)
        ->and($btnRoutes->first()->uri())->toBe('api/snap/v1/transfer-va/payment');
});

it('menyertakan header deprecation pada alias legacy /api', function () {
    $author = User::factory()->create();

    Article::create([
        'author_id' => $author->id,
        'title' => 'Artikel Deprecation',
        'content' => '<p>Header uji.</p>',
        'category' => 'Berita',
        'views' => 0,
        'is_published' => true,
        'is_featured' => false,
        'published_at' => now(),
    ]);

    $legacy = $this->getJson('/api/articles');
    $v1 = $this->getJson('/api/v1/articles');

    $legacy->assertOk()
        ->assertHeader('Deprecation', 'true')
        ->assertHeader('Link', '</api/v1>; rel="successor-version"');

    $v1->assertOk()
        ->assertHeaderMissing('Deprecation');
});
