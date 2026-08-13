<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;

class BackfillProductDefaultUnits extends Command
{
    protected $signature = 'products:backfill-default-units
                            {--cooperative= : Batasi ke cooperative_id tertentu}
                            {--dry-run : Tampilkan jumlah saja tanpa menulis ke database}';

    protected $description = 'Buat satuan default untuk produk legacy yang belum punya product_units aktif';

    public function handle(): int
    {
        $cooperativeId = $this->option('cooperative');
        $dryRun = (bool) $this->option('dry-run');

        $query = Product::query()
            ->when($cooperativeId, fn ($q) => $q->where('cooperative_id', $cooperativeId))
            ->whereDoesntHave('units', fn ($q) => $q->where('is_active', true));

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('Tidak ada produk yang perlu di-backfill.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("Dry run: {$total} produk akan dibuatkan satuan default.");

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $created = 0;

        $query->orderBy('id')->chunkById(100, function ($products) use ($bar, &$created) {
            foreach ($products as $product) {
                $product->ensureDefaultUnit();
                $created++;
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->info("Selesai. {$created} produk sekarang punya satuan default.");

        return self::SUCCESS;
    }
}
