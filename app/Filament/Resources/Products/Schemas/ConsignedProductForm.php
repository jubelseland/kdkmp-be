<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Resources\Consignments\Actions\ConsignmentForms;
use App\Models\Product;
use App\Services\Consignment\ConsignmentProductService;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Isian barang titipan di formulir Produk. Disimpan di kunci sendiri karena sebagian nama isiannya sama dengan
 * barang toko, dan disimpan lewat layanan titipan supaya riwayat harganya tercatat.
 */
class ConsignedProductForm
{
    public const STATE_KEY = 'titipan';

    public static function make(bool $editing): Group
    {
        return Group::make([
            Section::make('Penitip dan barang')
                ->description($editing ? 'Penitip, satuan, dan cara jualnya tidak bisa diganti.' : 'Barang yang sama dari penitip lain didaftarkan sendiri-sendiri.')
                ->schema([
                    ConsignmentForms::activeSupplierSelect()
                        ->visible(! $editing),
                    ...ConsignmentForms::details($editing),
                ]),
            Section::make('Harga dan bagi hasil')
                ->description($editing ? 'Harga baru berlaku untuk barang yang belum terjual. Sepakati dulu dengan penitip.' : null)
                ->schema(ConsignmentForms::prices(fn (Get $get): bool => (bool) $get('is_weighed'))),
        ])->statePath(self::STATE_KEY)->columnSpanFull();
    }

    /** @return array<string, mixed> */
    public static function fill(Product $product): array
    {
        return [
            ...$product->only(['name', 'barcode', 'description', 'is_weighed', 'expiry_alert_days', 'food_permit_number', 'halal_number']),
            'category' => $product->consignment_category->value,
            ...app(ConsignmentProductService::class)->currentPrices($product),
        ];
    }
}
