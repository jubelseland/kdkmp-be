<?php

namespace App\Observers;

use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Str;
use RuntimeException;

class ProductObserver
{
    /**
     * Handle the Product "creating" event.
     * Auto-generate SKU, barcode, and slug jika kosong.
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

        // Auto-generate unique slug if empty or ensure uniqueness
        if ($cooperativeId && $product->name) {
            $product->slug = $this->generateUniqueSlug($product->name, $cooperativeId);
        }
    }

    /**
     * Handle the Product "updating" event.
     * Auto-generate SKU, barcode, and slug jika di-hapus/kosong.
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

        // Regenerate slug if name changed to ensure uniqueness
        if ($cooperativeId && $product->isDirty('name') && $product->name) {
            $product->slug = $this->generateUniqueSlug($product->name, $cooperativeId, $product->id);
        }
    }

    /**
     * Get cooperative_id from product or its store.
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
        $lastProduct = Product::withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('sku', 'LIKE', $prefix.'%')
            ->orderBy('sku', 'desc')
            ->first();

        if ($lastProduct && preg_match('/-(\d+)$/', $lastProduct->sku, $matches)) {
            $sequence = intval($matches[1]) + 1;
        } else {
            $sequence = 1;
        }

        // Format: GRO-20241110-0001
        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Generate unique barcode untuk product.
     * Format: 13 digit numeric (EAN-13 compatible)
     */
    protected function generateBarcode(int $cooperativeId): string
    {
        $maxAttempts = 10;
        $attempt = 0;

        do {
            // Generate 13 digit barcode
            // Format: 2{cooperative_id(2digit)}{timestamp(8digit)}{random(2digit)}
            $cooperativePart = str_pad(substr((string) $cooperativeId, -2), 2, '0', STR_PAD_LEFT);
            $timestampPart = substr((string) time(), -8); // Last 8 digits of timestamp
            $randomPart = str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT);

            $barcode = '2'.$cooperativePart.$timestampPart.$randomPart;

            // Check uniqueness dalam cooperative yang sama
            $exists = Product::withTrashed()
                ->where('cooperative_id', $cooperativeId)
                ->where('barcode', $barcode)
                ->exists();

            if (! $exists) {
                return $barcode;
            }

            $attempt++;
            usleep(100000); // Wait 0.1 second before retry

        } while ($attempt < $maxAttempts);

        // Fallback: jika masih duplikat setelah 10 attempts, gunakan microtime
        $microPart = str_pad((string) mt_rand(0, 999), 3, '0', STR_PAD_LEFT);

        return '2'.$cooperativePart.substr((string) time(), -7).$microPart;
    }

    /**
     * Generate unique slug untuk product.
     * Jika slug sudah ada, tambahkan suffix -2, -3, dst.
     *
     * @param  int|null  $excludeId  ID produk yang di-exclude (untuk update)
     */
    protected function generateUniqueSlug(string $name, int $cooperativeId, ?int $excludeId = null): string
    {
        $baseSlug = Str::slug($name);
        $slug = $baseSlug;
        $counter = 2;

        // Loop sampai menemukan slug yang unik
        while ($this->slugExists($slug, $cooperativeId, $excludeId)) {
            $slug = $baseSlug.'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    /**
     * Check apakah slug sudah ada di cooperative yang sama.
     *
     * @param  int|null  $excludeId  ID produk yang di-exclude (untuk update)
     */
    protected function slugExists(string $slug, int $cooperativeId, ?int $excludeId = null): bool
    {
        $query = Product::withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('slug', $slug);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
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
     * Barang titipan yang pernah diterima punya nota, hitungan, dan hak penitip, jadi hanya boleh dinonaktifkan.
     */
    public function deleting(Product $product): void
    {
        if ($product->is_consignment && $product->consignmentReceiptItems()->exists()) {
            throw new RuntimeException("{$product->name} adalah barang titipan anggota, jadi tidak bisa dihapus. Nonaktifkan di Titipan Anggota.");
        }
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
