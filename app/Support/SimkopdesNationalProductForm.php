<?php

namespace App\Support;

use App\Models\SimkopdesNationalProduct;
use App\Services\Simkopdes\SimkopdesNationalProductSyncService;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

final class SimkopdesNationalProductForm
{
    public static function isEnabled(): bool
    {
        return (bool) config('simkopdes.enabled');
    }

    public static function fallbackProductCode(): string
    {
        return (string) config('simkopdes.fallback_unmapped_product_code');
    }

    /**
     * Search local cache; optionally pull from SIMKOPDES API first when admin types in the form.
     *
     * @return array<string, string>
     */
    public static function searchOptions(string $search, int $limit = 50): array
    {
        $search = trim($search);

        if ($search !== '' && self::isEnabled()) {
            app(SimkopdesNationalProductSyncService::class)->syncSearchFromApi($search);
        }

        return self::localSearchOptions($search, $limit);
    }

    /**
     * @return array<string, string>
     */
    public static function localSearchOptions(string $search, int $limit = 50): array
    {
        $fallbackCode = self::fallbackProductCode();
        $search = trim($search);

        $products = SimkopdesNationalProduct::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('product_code', 'like', '%'.$search.'%');
                });
            })
            ->orderByRaw('CASE WHEN product_code = ? THEN 0 ELSE 1 END', [$fallbackCode])
            ->orderBy('name')
            ->limit($limit)
            ->get(['product_code', 'name']);

        $options = [];

        foreach ($products as $product) {
            $options[$product->product_code] = self::formatOptionLabel($product->product_code, $product->name);
        }

        if (! array_key_exists($fallbackCode, $options)) {
            $fallback = SimkopdesNationalProduct::query()
                ->where('product_code', $fallbackCode)
                ->first(['product_code', 'name']);

            if ($fallback !== null) {
                $options = [
                    $fallback->product_code => self::formatOptionLabel($fallback->product_code, $fallback->name),
                ] + $options;
            }
        }

        return $options;
    }

    public static function optionLabel(?string $productCode): ?string
    {
        if ($productCode === null || $productCode === '') {
            return null;
        }

        $product = SimkopdesNationalProduct::query()
            ->where('product_code', $productCode)
            ->first(['product_code', 'name']);

        if ($product === null) {
            return $productCode;
        }

        return self::formatOptionLabel($product->product_code, $product->name);
    }

    public static function applySelection(?string $productCode, Set|callable $set, Get|callable|null $get = null): void
    {
        if ($productCode === null || $productCode === '') {
            return;
        }

        $national = SimkopdesNationalProduct::query()
            ->where('product_code', $productCode)
            ->first(['product_code', 'name', 'barcode']);

        if ($national === null) {
            return;
        }

        $set('name', $national->name);

        if ($get !== null && blank($get('barcode')) && filled($national->barcode)) {
            $set('barcode', $national->barcode);
        }
    }

    public static function formatOptionLabel(string $productCode, string $name): string
    {
        return $productCode.' — '.$name;
    }
}
