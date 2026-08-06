<?php

use App\Enums\CooperativeType;
use App\Models\Article;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\ProductCategory;
use App\Models\Store;
use App\Models\User;
use App\Services\ProductCategoryService;
use App\Services\Simkopdes\SimkopdesMemberInboundService;
use App\Services\StoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('membuat slug store unik saat soft-deleted slug sudah dipakai', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-store-soft-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Store Soft',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko Utama',
        'store_type' => 'grocery',
        'is_active' => true,
    ]);
    expect($deleted->slug)->toBe('toko-utama');
    $deleted->delete();

    // Simulasikan urutan Filament: name diisi dulu sebelum cooperative_id.
    $store = new Store;
    $store->fill([
        'name' => 'Toko Utama',
        'store_type' => 'grocery',
        'is_active' => true,
        'cooperative_id' => $cooperative->id,
    ]);
    $store->save();

    expect($store->slug)->toBe('toko-utama-2')
        ->and($store->id)->not->toBe($deleted->id);
});

it('merestore store soft-deleted saat create ulang slug yang sama', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-store-restore-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Store Restore',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = Store::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Toko Utama',
        'store_type' => 'grocery',
        'is_active' => true,
    ]);
    $deleted->delete();

    $result = app(StoreService::class)->createOrRestore([
        'name' => 'Toko Utama',
        'store_type' => 'grocery',
        'description' => 'Diperbarui',
        'is_active' => true,
    ], $cooperative->id);

    expect($result->restored)->toBeTrue()
        ->and($result->store->id)->toBe($deleted->id)
        ->and($result->store->slug)->toBe('toko-utama')
        ->and($result->store->deleted_at)->toBeNull()
        ->and($result->store->description)->toBe('Diperbarui');
});

it('membuat slug product category unik saat soft-deleted slug sudah dipakai', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-cat-soft-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Category Soft',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = ProductCategory::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Sembako',
        'type' => 'grocery',
        'is_active' => true,
    ]);
    expect($deleted->slug)->toBe('sembako');
    $deleted->delete();

    // Simulasikan urutan Filament: name diisi dulu sebelum cooperative_id.
    $category = new ProductCategory;
    $category->fill([
        'name' => 'Sembako',
        'type' => 'grocery',
        'is_active' => true,
        'cooperative_id' => $cooperative->id,
    ]);
    $category->save();

    expect($category->slug)->toBe('sembako-2');
});

it('merestore product category soft-deleted saat create ulang slug yang sama', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-cat-restore-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Category Restore',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $deleted = ProductCategory::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Sembako',
        'type' => 'grocery',
        'is_active' => true,
    ]);
    $deleted->delete();

    $result = app(ProductCategoryService::class)->createOrRestore([
        'name' => 'Sembako',
        'type' => 'grocery',
        'display_order' => 1,
        'description' => 'Diperbarui',
    ], $cooperative->id);

    expect($result->restored)->toBeTrue()
        ->and($result->productCategory->id)->toBe($deleted->id)
        ->and($result->productCategory->slug)->toBe('sembako')
        ->and($result->productCategory->deleted_at)->toBeNull()
        ->and($result->productCategory->description)->toBe('Diperbarui');
});

it('membuat slug article unik saat soft-deleted slug sudah dipakai', function (): void {
    $author = User::factory()->create();

    $deleted = Article::create([
        'author_id' => $author->id,
        'title' => 'Berita Koperasi',
        'content' => 'Isi',
        'category' => 'Umum',
        'is_published' => false,
    ]);
    expect($deleted->slug)->toBe('berita-koperasi');
    $deleted->delete();

    $article = Article::create([
        'author_id' => $author->id,
        'title' => 'Berita Koperasi',
        'content' => 'Isi baru',
        'category' => 'Umum',
        'is_published' => false,
    ]);

    expect($article->slug)->toBe('berita-koperasi-2');
});

it('merestore member soft-deleted saat inbound simkopdes dengan nik sama', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-simkopdes-soft-'.uniqid(),
        'nik' => '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT),
        'name' => 'Koperasi Simkopdes Soft',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
        'address' => 'Alamat koperasi',
    ]);

    $deleted = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201010101890099',
        'full_name' => 'Anggota Lama',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '08123',
        'membership_status' => 'inactive',
    ]);
    $deleted->delete();

    $member = app(SimkopdesMemberInboundService::class)->apply([
        'nikop' => $cooperative->nik,
        'nik' => '3201010101890099',
        'nama' => 'Anggota Baru',
        'jenis_kelamin' => 'L',
        'phone' => '08123456789',
    ]);

    expect($member->id)->toBe($deleted->id)
        ->and($member->deleted_at)->toBeNull()
        ->and($member->full_name)->toBe('Anggota Baru')
        ->and(Member::withTrashed()->where('cooperative_id', $cooperative->id)->where('nik', '3201010101890099')->count())->toBe(1);
});
