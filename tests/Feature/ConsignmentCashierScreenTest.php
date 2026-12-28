<?php

declare(strict_types=1);

use App\Livewire\Pos;
use App\Models\ConsignmentReturn;
use App\Models\PosTransaction;
use App\Services\PosOfflineCatalogBuilder;
use App\Services\PosReceiptPayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\ConsignmentWorld;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = ConsignmentWorld::create();
    $this->cashier = function () {
        session()->flush();
        $this->actingAs($this->world->manager);

        return Livewire::test(Pos::class);
    };
});

it('memperingatkan kasir dan mencatat retur langsung dari layar kasir', function () {
    $product = $this->world->product();
    $this->world->receive($product, 10, '+2 days');

    ($this->cashier)()
        ->assertSee('Keripik Singkong (2 hari lagi)')
        ->assertSee('Cek tanggal di kemasannya')
        ->callAction('returnConsignment', ['product_id' => $product->id, 'reason' => 'near_expiry', 'quantity' => '10'])
        ->assertDontSee('mendekati kedaluwarsa');

    expect(ConsignmentReturn::query()->sole()->quantity)->toBe(10)
        ->and($product->refresh()->stock_quantity)->toBe(0);
});

it('tidak menampilkan apa pun tentang titipan bila fiturnya mati', function () {
    $this->world->cooperative->forceFill(['consignment_enabled' => false])->save();

    ($this->cashier)()->assertActionHidden('returnConsignment')->assertDontSee('Titipan mendekati');
});

it('hanya menampilkan sisa yang belum kedaluwarsa', function () {
    $product = $this->world->product();
    $this->world->receive($product, 10, '+1 days');
    $this->world->receive($product, 20, '+30 days');
    $this->travel(3)->days();

    ($this->cashier)()->assertSee('stok 20');
    $this->travel(40)->days();
    ($this->cashier)()->assertSeeInOrder(['Keripik Singkong', 'kedaluwarsa']);
});

it('menampilkan timbangan dalam kg, memberi kunci sendiri tiap penimbangan, dan mencetak beratnya', function () {
    $product = $this->world->product('Cabai Rawit', ['category' => 'farm', 'is_weighed' => true], ['value' => 40000, 'selling_price' => 50000]);
    $this->world->receive($product, '3,5', '+30 days');

    $page = ($this->cashier)()
        ->assertSee('stok 3,5 kg')
        ->assertSee('/kg')
        ->callAction('weighProduct', ['weight' => '1,25'], ['product' => $product->id])
        ->callAction('weighProduct', ['weight' => '0,5'], ['product' => $product->id]);
    $items = $page->get('order_items');

    expect($items)->toHaveCount(2)->and($items[0]['line_key'])->not->toBe($items[1]['line_key']);

    $page->set('payment_method_id', $this->world->cash->id)->set('cash_received', '87.500')->call('checkout')->assertHasNoErrors();
    $names = array_column(PosReceiptPayloadBuilder::forBluetooth(PosTransaction::query()->latest('id')->firstOrFail())['items'], 'product_name');

    expect($names)->toBe(['Cabai Rawit 1,25 kg', 'Cabai Rawit 0,5 kg']);
});

it('membawa dasar hak penitip, timbangan, dan kedaluwarsa ke katalog offline', function () {
    $product = $this->world->product();
    $this->world->receive($product, 10, '+2 days');
    $this->world->receive($product, 5, '+2 days');
    $own = $this->world->ownProduct();
    $catalog = collect(app(PosOfflineCatalogBuilder::class)->build($this->world->cooperative->id)['products'])->keyBy('id');

    expect($catalog[$product->id]['consignment'])->toBe(['scheme' => 'margin', 'value' => 10000.0])
        ->and($catalog[$product->id]['expiries'])->toBe([['expires_on' => today()->addDays(2)->toDateString(), 'quantity' => 15]])
        ->and($catalog[$own->id]['consignment'])->toBeNull()
        ->and($catalog[$own->id]['expiries'])->toBe([]);
});
