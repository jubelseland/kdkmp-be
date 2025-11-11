<?php

namespace App\Observers;

use App\Models\Product;
use App\Models\Store;

class ProductObserver
{
    /**
     * Handle the Product "creating" event.
     * Auto-generate SKU dan barcode jika kosong.
     */
    public function creating(Product $product): void
    {
        // Get cooperative_id from store if not set
        $cooperativeId = $this->getCooperativeId($product);

        if (empty($product->sku) && $cooperativeId) {
            $product->sku = $this->generateSKU($product->type, $cooperativeId);
        }

        if (empty($product->barcode) && $cooperativeId) {
            $product->barcode = $this->generateBarcode($cooperativeId);
        }
    }

    /**
     * Handle the Product "updating" event.
     * Auto-generate SKU dan barcode jika di-hapus/kosong.
     */
    public function updating(Product $product): void
    {
        // Get cooperative_id from store if not set
        $cooperativeId = $this->getCooperativeId($product);

        if (empty($product->sku) && $cooperativeId) {
            $product->sku = $this->generateSKU($product->type, $cooperativeId);
        }

        if (empty($product->barcode) && $cooperativeId) {
            $product->barcode = $this->generateBarcode($cooperativeId);
        }
    }

    /**
     * Get cooperative_id from product or its store.
     * 
     * @param Product $product
     * @return int|null
     */
    protected function getCooperativeId(Product $product): ?int
    {
        // If cooperative_id already set, use it
        if ($product->cooperative_id) {
            return $product->cooperative_id;
        }

        // If store_id exists, get cooperative_id from store
        if ($product->store_id) {
            $store = Store::find($product->store_id);
            return $store?->cooperative_id;
        }

        return null;
    }

    /**
     * Generate unique SKU untuk product.
     * Format: {TYPE}-{YYYYMMDD}-{SEQUENCE}
     * Example: GRO-20241110-0001, PHR-20241110-0002
     * 
     * @param string $type
     * @param int $cooperativeId
     * @return string
     */
    protected function generateSKU(string $type, int $cooperativeId): string
    {
        // Map type ke kode 3 huruf
        $typeCode = match ($type) {
            'grocery' => 'GRO',
            'pharmacy' => 'PHR',
            'general' => 'GEN',
            default => 'PRD',
        };

        // Get current date
        $date = date('Ymd'); // Format: YYYYMMDD

        // Get sequence number untuk hari ini
        $prefix = "{$typeCode}-{$date}-";

        // Cari SKU terakhir dengan prefix yang sama di cooperative yang sama
        $lastProduct = Product::where('cooperative_id', $cooperativeId)
            ->where('sku', 'LIKE', $prefix . '%')
            ->orderBy('sku', 'desc')
            ->first();

        if ($lastProduct && preg_match('/-(\d+)$/', $lastProduct->sku, $matches)) {
            $sequence = intval($matches[1]) + 1;
        } else {
            $sequence = 1;
        }

        // Format: GRO-20241110-0001
        return $prefix . str_pad((string)$sequence, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Generate unique barcode untuk product.
     * Format: 13 digit numeric (EAN-13 compatible)
     * 
     * @param int $cooperativeId
     * @return string
     */
    protected function generateBarcode(int $cooperativeId): string
    {
        $maxAttempts = 10;
        $attempt = 0;

        do {
            // Generate 13 digit barcode
            // Format: 2{cooperative_id(2digit)}{timestamp(8digit)}{random(2digit)}
            $cooperativePart = str_pad(substr((string)$cooperativeId, -2), 2, '0', STR_PAD_LEFT);
            $timestampPart = substr((string)time(), -8); // Last 8 digits of timestamp
            $randomPart = str_pad((string)mt_rand(0, 99), 2, '0', STR_PAD_LEFT);

            $barcode = '2' . $cooperativePart . $timestampPart . $randomPart;

            // Check uniqueness dalam cooperative yang sama
            $exists = Product::where('cooperative_id', $cooperativeId)
                ->where('barcode', $barcode)
                ->exists();

            if (!$exists) {
                return $barcode;
            }

            $attempt++;
            usleep(100000); // Wait 0.1 second before retry

        } while ($attempt < $maxAttempts);

        // Fallback: jika masih duplikat setelah 10 attempts, gunakan microtime
        $microPart = str_pad((string)mt_rand(0, 999), 3, '0', STR_PAD_LEFT);
        return '2' . $cooperativePart . substr((string)time(), -7) . $microPart;
    }

    /**
     * Handle the Product "created" event.
     */
    public function created(Product $product): void
    {
        //
    }

    /**
     * Handle the Product "updated" event.
     */
    public function updated(Product $product): void
    {
        //
    }

    /**
     * Handle the Product "deleted" event.
     */
    public function deleted(Product $product): void
    {
        //
    }

    /**
     * Handle the Product "restored" event.
     */
    public function restored(Product $product): void
    {
        //
    }

    /**
     * Handle the Product "force deleted" event.
     */
    public function forceDeleted(Product $product): void
    {
        //
    }
}
