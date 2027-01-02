<?php

declare(strict_types=1);

use App\Exceptions\StockDocumentException;
use App\Exports\StockCardExport;
use App\Livewire\Pos;
use App\Models\Inventory;
use App\Models\InventoryItem;
use App\Models\ShuPeriod;
use App\Models\StockMovement;
use App\Repositories\MarketplaceRepository;
use App\Services\MemberResignationService;
use App\Services\ShuDistributionService;
use App\Services\Simkopdes\SimkopdesProductTransactionPayloadMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ConsignmentWorld;

uses(RefreshDatabase::class);

/** Bagian lain aplikasi tidak boleh memperlakukan titipan sebagai barang koperasi. */
beforeEach(function () {
    $this->world = ConsignmentWorld::create();
});

it('tidak menampilkan titipan di toko daring', function () {
    $own = $this->world->ownProduct();
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $marketplace = app(MarketplaceRepository::class);

    expect($marketplace->paginateProducts($this->world->cooperative->id)->pluck('id')->all())->toBe([$own->id])
        ->and($marketplace->paginateStoreProducts($this->world->store->id)->pluck('id')->all())->toBe([$own->id])
        ->and($marketplace->findActiveProduct($this->world->cooperative->id, (string) $chips->id))->toBeNull();
});

it('menolak titipan di dokumen stok koperasi', function () {
    $chips = $this->world->product();
    $inventory = Inventory::create([
        'cooperative_id' => $this->world->cooperative->id, 'store_id' => $this->world->store->id, 'type' => 'in',
        'source' => 'purchase', 'total' => 0,
    ]);

    expect(fn () => InventoryItem::create(['inventory_id' => $inventory->id, 'product_id' => $chips->id, 'cost_price' => 1, 'stock' => 0, 'quantity' => 5]))
        ->toThrow(StockDocumentException::class, 'barang titipan')
        ->and($chips->refresh()->stock_quantity)->toBe(0);
});

it('menahan pengunduran diri penitip yang barangnya masih di toko', function () {
    $this->world->receive($this->world->product(), 10);

    expect(fn () => app(MemberResignationService::class)->assertCanRequest($this->world->sitiMember))->toThrow(Exception::class, 'masih ada barang titipannya di toko');
});

it('menghitung belanja titipan secara penuh untuk SHU pembeli', function () {
    $buyer = $this->world->member('Budi Pembeli');
    $chips = $this->world->product();
    $this->world->receive($chips, 10);
    $this->world->sell([[$chips, 2]], buyer: $buyer);

    $bases = (new ReflectionMethod(ShuDistributionService::class, 'jasaUsahaBases'))->invoke(
        app(ShuDistributionService::class),
        new ShuPeriod(['cooperative_id' => $this->world->cooperative->id, 'period_start_date' => today()->startOfYear(), 'period_end_date' => today()->endOfYear()]),
        [$buyer->id, $this->world->sitiMember->id],
    );

    expect(json_encode($bases))->toContain('24000');
});

it('melaporkan berat timbangan dalam kg ke SIMKOPDES dan di ekspor kartu stok', function () {
    $this->world->cooperative->forceFill(['nik' => '3603000000001'])->save();
    $chili = $this->world->product('Cabai Rawit', ['category' => 'farm', 'is_weighed' => true], ['value' => 40000, 'selling_price' => 50000]);
    $this->world->receive($chili, '3,5');
    $this->actingAs($this->world->manager);
    session()->flush();
    Livewire\Livewire::test(Pos::class)
        ->callAction('weighProduct', ['weight' => '2,25'], ['product' => $chili->id])
        ->set('payment_method_id', $this->world->cash->id)
        ->set('cash_received', '112.500')
        ->call('checkout')
        ->assertHasNoErrors();

    $report = app(SimkopdesProductTransactionPayloadMapper::class)->productTransaction($this->world->cooperative->refresh(), today(), today());
    $export = new StockCardExport($chili->refresh(), StockMovement::query()->where('product_id', $chili->id));
    $rows = $export->collection()->map(fn (StockMovement $row): array => array_slice($export->map($row), 3, 3))->all();

    expect($report['laporan_transaksi'][0]['volume_transaksi_produk'])->toBe(2)
        ->and($report['laporan_transaksi'][0]['nilai_transaksi_produk'])->toBe(112500)
        ->and($rows)->toEqual([[3.5, null, 3.5], [null, 2.25, 1.25]]);
});
