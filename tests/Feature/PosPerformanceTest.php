<?php

use App\Enums\CooperativeType;
use App\Filament\Pages\Pos as PosPage;
use App\Livewire\Pos;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Support\PermissionTeam;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    session()->flush();

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Cepat',
        'slug' => 'koperasi-cepat',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $store = Store::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Toko Cepat',
        'slug' => 'toko-cepat',
        'store_type' => 'grocery',
        'is_official' => true,
        'is_active' => true,
    ]);

    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);

    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);
    Permission::firstOrCreate(['name' => PosPage::SHIELD_PERMISSION, 'guard_name' => 'web']);
    $role = Role::findOrCreate('kasir-cepat', 'web');
    $role->givePermissionTo(PosPage::SHIELD_PERMISSION);
    PermissionTeam::syncUserRoles($this->user, [$role->id]);
    PermissionTeam::activate((int) $this->cooperative->id);
    $this->user->unsetRelation('roles');

    $this->product = Product::create([
        'cooperative_id' => $this->cooperative->id,
        'store_id' => $store->id,
        'name' => 'Gula 1kg',
        'slug' => 'gula-1kg',
        'sku' => 'GL1',
        'unit' => 'pcs',
        'purchase_price' => 12000,
        'selling_price' => 15000,
        'stock_quantity' => 100,
        'is_active' => true,
    ]);
    $this->product->ensureDefaultUnit();

    $this->actingAs($this->user);
});

function posMember(int $cooperativeId, int $number, array $attributes = []): Member
{
    return Member::create([
        'cooperative_id' => $cooperativeId,
        'member_number' => sprintf('AG-%04d', $number),
        'full_name' => sprintf('Anggota %04d', $number),
        'nik' => str_pad((string) $number, 16, '0', STR_PAD_LEFT),
        'membership_status' => 'active',
        'join_date' => now()->toDateString(),
        ...$attributes,
    ]);
}

/** @return array<int, string> */
function posQueriesDuring(Closure $action): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $action();
    DB::disableQueryLog();

    return array_column(DB::getQueryLog(), 'query');
}

it('tidak menambah query saat jumlah kategori bertambah', function () {
    $countFor = function (int $categories): int {
        foreach (range(1, $categories) as $i) {
            ProductCategory::create(['cooperative_id' => $this->cooperative->id, 'name' => "Kategori {$categories}-{$i}", 'type' => 'grocery']);
        }
        $component = Livewire::test(Pos::class);

        return count(posQueriesDuring(fn () => $component->call('addToOrder', $this->product->id)));
    };

    $few = $countFor(2);
    session()->flush();

    expect($countFor(15))->toBe($few);
});

it('tidak memuat data anggota saat menambah barang', function () {
    posMember($this->cooperative->id, 1);
    $component = Livewire::test(Pos::class)->assertDontSee('Anggota 0001');

    $queries = posQueriesDuring(fn () => $component->call('addToOrder', $this->product->id));

    expect(implode("\n", $queries))->not->toContain('`members`')->not->toContain('`product_categories`');
});

it('membatasi hasil pencarian anggota', function () {
    foreach (range(1, Pos::MEMBER_SEARCH_LIMIT + 5) as $i) {
        posMember($this->cooperative->id, $i);
    }

    $component = Livewire::test(Pos::class);
    $results = $component->instance()->searchMembers('');

    expect($results)->toHaveCount(Pos::MEMBER_SEARCH_LIMIT)
        ->and($results[0]['name'])->toBe('Anggota 0001');
});

it('mencari anggota lewat nama, nomor, atau telepon', function (string $term) {
    $target = posMember($this->cooperative->id, 7, ['full_name' => 'Siti Rahma', 'phone' => '628555000111']);
    posMember($this->cooperative->id, 8);

    $results = Livewire::test(Pos::class)->instance()->searchMembers($term);

    expect(array_column($results, 'id'))->toBe([$target->id]);
})->with(['rahma', 'AG-0007', '000111']);

it('hanya mencari anggota aktif koperasi sendiri', function () {
    $own = posMember($this->cooperative->id, 1);
    posMember($this->cooperative->id, 2, ['membership_status' => 'inactive']);
    posMember($this->cooperative->id + 1, 3);

    $results = Livewire::test(Pos::class)->instance()->searchMembers('Anggota');

    expect(array_column($results, 'id'))->toBe([$own->id]);
});

it('memperlakukan karakter wildcard sebagai teks biasa', function () {
    posMember($this->cooperative->id, 1);

    expect(Livewire::test(Pos::class)->instance()->searchMembers('%'))->toBe([]);
});

it('mengingat anggota terpilih setelah halaman dimuat ulang dan melepasnya saat reset', function () {
    $member = posMember($this->cooperative->id, 1);

    Livewire::test(Pos::class)
        ->set('member_id', $member->id)
        ->assertSet('selectedMember.name', 'Anggota 0001');

    Livewire::test(Pos::class)
        ->assertSet('selectedMember.number', 'AG-0001')
        ->call('resetOrder')
        ->assertSet('selectedMember', null);
});
