<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\ProductFifoStockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RebuildProductStockLayers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:rebuild-product-stock-layers {--apply : Simpan perbaikan; tanpa opsi ini hanya menampilkan selisih}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Samakan lapisan stok FIFO dengan stok produk yang tidak sinkron';

    /**
     * Execute the console command.
     */
    public function handle(ProductFifoStockService $fifo): int
    {
        $apply = (bool) $this->option('apply');
        $rows = [];

        // Lapisan titipan memuat setoran asalnya, jadi tidak bisa dibangun ulang dari jumlah stok.
        Product::query()->ownGoods()->with('store')->chunkById(200, function ($products) use ($fifo, $apply, &$rows): void {
            foreach ($products as $product) {
                $layers = $fifo->remainingQuantityForProduct((int) $product->id);

                if ($layers === (int) $product->stock_quantity) {
                    continue;
                }

                $rows[] = [$product->id, $product->name, $product->store?->name, $product->stock_quantity, $layers];

                if ($apply) {
                    DB::transaction(fn () => $fifo->reconcileLayersWithStock(
                        Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail()
                    ));
                }
            }
        });

        if ($rows === []) {
            $this->info('Semua lapisan stok sudah sinkron.');

            return self::SUCCESS;
        }

        $this->table(['ID', 'Produk', 'Toko', 'Stok', 'Lapisan'], $rows);
        $this->info($apply
            ? count($rows).' produk disinkronkan.'
            : count($rows).' produk tidak sinkron. Jalankan lagi dengan --apply untuk memperbaiki.');

        return self::SUCCESS;
    }
}
