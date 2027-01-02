<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Enums\ConsignmentCategory;
use App\Enums\ConsignmentScheme;
use App\Models\ConsignmentTerm;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Supplier;
use App\Models\User;
use App\Support\ConsignmentPricing;
use App\Support\ConsignmentQuantity;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Daftar barang titipan: siapa penitipnya, harga, dan pembagian hasilnya.
 *
 * Setiap perubahan harga atau komisi menulis baris baru di riwayat kesepakatan dan langsung berlaku untuk barang
 * yang belum terjual. Harga berapa pun (anggota, bertingkat, satuan lain) tidak boleh di bawah hak penitip.
 *
 * Bentuk `$prices`:
 * value (bagian penitip), selling_price, scheme? (bawaan: margin), member_selling_price?, tiers? (min_quantity, price, member_price?),
 * extra_units? (id?, label, unit, conversion_factor, selling_price, member_selling_price?, tiers?).
 */
class ConsignmentProductService
{
    /** Barang bersatuan ini dijual per timbangan. */
    public const WEIGHED_UNIT = 'kg';

    public function __construct(private readonly ConsignmentAccess $access) {}

    /**
     * Daftarkan barang baru milik satu penitip. Barang serupa dari penitip lain didaftarkan sebagai barang lain.
     *
     * @param  array<string, mixed>  $data  name, category, unit, is_weighed, barcode, description, expiry_alert_days, food_permit_number, halal_number
     * @param  array<string, mixed>  $prices
     *
     * @throws RuntimeException
     */
    public function register(Supplier $supplier, array $data, array $prices, User $actor): Product
    {
        $cooperativeId = (int) $supplier->cooperative_id;
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_MANAGE_TERMS);
        $this->access->assertEnabled($cooperativeId);
        $this->access->assertCanConsign($supplier, $cooperativeId);

        $category = $this->category($data);
        $unit = ($data['is_weighed'] ?? false) ? self::WEIGHED_UNIT : trim((string) ($data['unit'] ?? ''));
        $isWeighed = $unit === self::WEIGHED_UNIT;
        $barcode = $this->text($data['barcode'] ?? null, 100);

        if ($unit === '') {
            throw new RuntimeException('Pilih satuan barang dulu.');
        }

        $prices = $this->validPrices($prices, $isWeighed);

        return DB::transaction(function () use ($supplier, $cooperativeId, $data, $category, $isWeighed, $unit, $barcode, $prices, $actor): Product {
            $this->assertBarcodeIsFree($cooperativeId, $barcode);

            $product = Product::create([
                'cooperative_id' => $cooperativeId,
                'store_id' => $this->access->officialStore($cooperativeId)->id,
                'name' => $this->name($data),
                'description' => $this->text($data['description'] ?? null, 1000),
                'barcode' => $barcode,
                'type' => $category === ConsignmentCategory::Craft ? 'general' : 'grocery',
                'unit' => $unit,
                'purchase_price' => 0,
                'selling_price' => $prices['selling_price'],
                'member_selling_price' => $prices['member_selling_price'],
                'stock_quantity' => 0,
                'is_consignment' => true,
                'supplier_id' => $supplier->id,
                'consignment_category' => $category,
                'expiry_alert_days' => $this->alertDays($data, $category),
                'is_weighed' => $isWeighed,
                'food_permit_number' => $this->text($data['food_permit_number'] ?? null, 60),
                'halal_number' => $this->text($data['halal_number'] ?? null, 60),
                'is_active' => true,
            ]);

            $this->applyPrices($product, $prices, $actor);

            return $product->refresh();
        });
    }

    /**
     * Ubah keterangan barang. Penitip, satuan utama, dan cara jual (timbangan atau buah) tidak bisa diganti.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws RuntimeException
     */
    public function updateDetails(Product $product, array $data, User $actor): Product
    {
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_MANAGE_TERMS);

        return DB::transaction(function () use ($product, $data): Product {
            $product = $this->lock($product);
            $category = $this->category($data);
            $barcode = $this->text($data['barcode'] ?? null, 100) ?? $product->barcode;
            $this->assertBarcodeIsFree((int) $product->cooperative_id, $barcode, (int) $product->id);

            $product->update([
                'name' => $this->name($data),
                'description' => $this->text($data['description'] ?? null, 1000),
                'barcode' => $barcode,
                'consignment_category' => $category,
                'expiry_alert_days' => $this->alertDays($data, $category),
                'food_permit_number' => $this->text($data['food_permit_number'] ?? null, 60),
                'halal_number' => $this->text($data['halal_number'] ?? null, 60),
            ]);

            return $product;
        });
    }

    /**
     * Ubah bagian penitip atau harga jual. Berlaku untuk semua barang yang belum terjual.
     *
     * @param  array<string, mixed>  $prices
     *
     * @throws RuntimeException
     */
    public function changePrices(Product $product, array $prices, User $actor): Product
    {
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_MANAGE_TERMS);

        return DB::transaction(function () use ($product, $prices, $actor): Product {
            $product = $this->lock($product);
            $prices = $this->validPrices($this->keepCommission($product, $prices), $product->is_weighed);
            $this->applyPrices($product, $prices, $actor);

            return $product->refresh();
        });
    }

    /** @throws RuntimeException */
    public function setActive(Product $product, bool $active, User $actor): Product
    {
        $this->access->authorize($actor, ConsignmentAccess::PERMISSION_MANAGE_TERMS);

        return DB::transaction(function () use ($product, $active): Product {
            $product = $this->lock($product);

            if (! $active && $product->stock_quantity > 0) {
                throw new RuntimeException("{$product->name} masih ada ".ConsignmentQuantity::format($product, $product->stock_quantity).' di toko. Hitung dan kembalikan dulu, baru dinonaktifkan.');
            }

            $product->update(['is_active' => $active]);

            return $product;
        });
    }

    /**
     * Layar hanya mengirim bagian penitip dalam rupiah. Selama harga jual dan bagian itu tidak diubah, kesepakatan
     * komisi yang lama tetap berlaku, misalnya saat hanya nama barangnya yang diganti.
     *
     * @param  array<string, mixed>  $prices
     * @return array<string, mixed>
     */
    private function keepCommission(Product $product, array $prices): array
    {
        $term = $product->consignmentTerm;

        if (! $term
            || $term->scheme === ConsignmentScheme::Margin
            || filled($prices['scheme'] ?? null)
            || (float) ($prices['selling_price'] ?? 0) !== (float) $product->selling_price
            || (float) ($prices['value'] ?? 0) !== $this->payablePerUnit($product)) {
            return $prices;
        }

        return [...$prices, 'scheme' => $term->scheme, 'value' => (float) $term->value];
    }

    private function payablePerUnit(Product $product): ?float
    {
        $term = $product->consignmentTerm;

        return $term ? ConsignmentPricing::payable($term->scheme, (float) $term->value, (float) $product->selling_price, 1) : null;
    }

    /**
     * Harga dan pembagian hasil yang berlaku sekarang, dalam bentuk yang diterima `changePrices()`.
     *
     * @return array<string, mixed>
     */
    public function currentPrices(Product $product): array
    {
        $product->loadMissing(['consignmentTerm', 'units.tiers']);
        $main = $product->units->firstWhere('is_default', true);
        $tiers = fn (?ProductUnit $unit): array => ($unit?->tiers ?? collect())->map(fn ($tier): array => [
            'min_quantity' => $tier->min_quantity,
            'price' => (float) $tier->price,
            'member_price' => $tier->member_price === null ? null : (float) $tier->member_price,
        ])->values()->all();

        return [
            // Kesepakatan komisi yang lama ditampilkan sebagai bagian penitip yang nilainya sama.
            'value' => $this->payablePerUnit($product),
            'selling_price' => (float) $product->selling_price,
            'member_selling_price' => $product->member_selling_price === null ? null : (float) $product->member_selling_price,
            'tiers' => $tiers($main),
            'extra_units' => $product->units
                ->where('is_active', true)
                ->where('is_default', false)
                ->map(fn (ProductUnit $unit): array => [
                    'id' => $unit->id,
                    'label' => $unit->label,
                    'unit' => $unit->unit,
                    'conversion_factor' => $unit->conversion_factor,
                    'selling_price' => (float) $unit->selling_price,
                    'member_selling_price' => $unit->member_selling_price === null ? null : (float) $unit->member_selling_price,
                    'tiers' => $tiers($unit),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Periksa dan rapikan harga. Semua harga dibulatkan ke rupiah.
     *
     * @param  array<string, mixed>  $prices
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public function validPrices(array $prices, bool $isWeighed): array
    {
        $scheme = ($prices['scheme'] ?? null) instanceof ConsignmentScheme
            ? $prices['scheme']
            : ConsignmentScheme::tryFrom((string) ($prices['scheme'] ?? '')) ?? ConsignmentScheme::Margin;

        $value = $prices['value'] ?? null;

        if (! is_numeric($value) || $value < 0) {
            throw new RuntimeException($scheme->valueLabel().' belum diisi.');
        }

        $value = $scheme === ConsignmentScheme::Percent ? round((float) $value, 2) : round((float) $value);
        $main = $this->validUnitPrice($prices, 1, $scheme, $value, 'Harga jual');

        if ($isWeighed) {
            if (($prices['tiers'] ?? []) !== [] || ($prices['extra_units'] ?? []) !== []) {
                throw new RuntimeException('Barang timbangan hanya punya harga per kg, tanpa harga bertingkat atau satuan lain.');
            }

            return ['scheme' => $scheme, 'value' => $value, ...$main, 'extra_units' => []];
        }

        $factors = [];
        $extraUnits = [];

        foreach (array_values($prices['extra_units'] ?? []) as $row) {
            $label = $this->text($row['label'] ?? null, 100);
            $factor = $row['conversion_factor'] ?? null;

            if ($label === null) {
                throw new RuntimeException('Nama satuan lain belum diisi, misalnya "Dus isi 12".');
            }

            if (! is_numeric($factor) || (int) $factor != $factor || (int) $factor < 2) {
                throw new RuntimeException("Isi {$label} harus bilangan bulat, paling sedikit 2.");
            }

            if (in_array((int) $factor, $factors, true)) {
                throw new RuntimeException("Ada dua satuan dengan isi {$factor}. Cukup satu saja.");
            }

            $factors[] = (int) $factor;
            $extraUnits[] = [
                'id' => isset($row['id']) && $row['id'] !== '' ? (int) $row['id'] : null,
                'label' => $label,
                'unit' => $this->text($row['unit'] ?? null, 50) ?? 'pack',
                'conversion_factor' => (int) $factor,
                ...$this->validUnitPrice($row, (int) $factor, $scheme, $value, "Harga {$label}"),
            ];
        }

        return ['scheme' => $scheme, 'value' => $value, ...$main, 'extra_units' => $extraUnits];
    }

    /**
     * Harga satu satuan beserta harga anggota dan harga bertingkatnya, semuanya paling rendah sebesar hak penitip.
     *
     * @param  array<string, mixed>  $row
     * @return array{selling_price: float, member_selling_price: float|null, tiers: list<array{min_quantity: int, price: float, member_price: float|null}>}
     */
    private function validUnitPrice(array $row, int $content, ConsignmentScheme $scheme, float $value, string $label): array
    {
        $sellingPrice = $this->price($row['selling_price'] ?? null, $label);
        $payable = ConsignmentPricing::exactPayable($scheme, $value, $sellingPrice, $content);

        if ($payable < 1) {
            throw new RuntimeException(match ($scheme) {
                ConsignmentScheme::Margin => 'Bagian penitip belum diisi.',
                ConsignmentScheme::Percent => 'Komisi terlalu besar, penitip tidak mendapat apa-apa.',
                ConsignmentScheme::Nominal => "Komisi lebih besar atau sama dengan {$this->lower($label)}, penitip tidak mendapat apa-apa.",
            });
        }

        $this->assertCovers($sellingPrice, $payable, $label);

        $memberPrice = ($row['member_selling_price'] ?? '') === '' || $row['member_selling_price'] === null
            ? null
            : $this->price($row['member_selling_price'], "{$label} untuk anggota");

        if ($memberPrice !== null) {
            $this->assertCovers($memberPrice, $payable, "{$label} untuk anggota");
        }

        $tiers = [];

        foreach (array_values($row['tiers'] ?? []) as $tier) {
            $minimum = $tier['min_quantity'] ?? null;

            if (! is_numeric($minimum) || (int) $minimum != $minimum || (int) $minimum < 2) {
                throw new RuntimeException('Jumlah minimal harga bertingkat harus bilangan bulat, paling sedikit 2.');
            }

            if (isset($tiers[(int) $minimum])) {
                throw new RuntimeException("Harga bertingkat untuk {$minimum} barang diisi dua kali.");
            }

            $tierLabel = "Harga beli {$minimum} atau lebih";
            $tierPrice = $this->price($tier['price'] ?? null, $tierLabel);
            $this->assertCovers($tierPrice, $payable, $tierLabel);
            $tierMemberPrice = ($tier['member_price'] ?? '') === '' || $tier['member_price'] === null
                ? null
                : $this->price($tier['member_price'], "{$tierLabel} untuk anggota");

            if ($tierMemberPrice !== null) {
                $this->assertCovers($tierMemberPrice, $payable, "{$tierLabel} untuk anggota");
            }

            $tiers[(int) $minimum] = ['min_quantity' => (int) $minimum, 'price' => $tierPrice, 'member_price' => $tierMemberPrice];
        }

        ksort($tiers);

        return ['selling_price' => $sellingPrice, 'member_selling_price' => $memberPrice, 'tiers' => array_values($tiers)];
    }

    private function assertCovers(float $price, float $payable, string $label): void
    {
        if ($price + 0.001 < $payable) {
            throw new RuntimeException(sprintf(
                '%s Rp%s lebih rendah dari bagian penitip Rp%s. Naikkan harganya, atau ubah bagiannya dengan persetujuan penitip.',
                $label,
                number_format($price, 0, ',', '.'),
                number_format(ceil($payable), 0, ',', '.'),
            ));
        }
    }

    /**
     * Tulis harga ke produk, satuannya, dan riwayat kesepakatan. Baris satuan diubah di tempat supaya nomornya tetap
     * dikenali perangkat kasir yang sedang offline. Tanpa perubahan, riwayat tidak bertambah.
     *
     * @param  array<string, mixed>  $prices  Hasil `validPrices()`.
     */
    private function applyPrices(Product $product, array $prices, User $actor): void
    {
        $product->update([
            'selling_price' => $prices['selling_price'],
            'member_selling_price' => $prices['member_selling_price'],
        ]);

        $units = ProductUnit::query()->where('product_id', $product->id)->get()->keyBy('id');
        $main = $units->firstWhere('is_default', true);
        $savedUnits = [$this->saveUnit($product, $main, [
            'label' => ucfirst((string) $product->unit),
            'unit' => (string) $product->unit,
            'conversion_factor' => ConsignmentQuantity::basePerPriceUnit($product),
            'is_default' => true,
            'sort_order' => 0,
        ], $prices)];

        foreach ($prices['extra_units'] as $position => $extra) {
            $existing = $extra['id'] !== null ? $units->get($extra['id']) : null;
            // Isi satuan yang berubah berarti satuan lain; baris lama tetap ada untuk penjualan yang belum terkirim.
            $existing = $existing && ! $existing->is_default && $existing->conversion_factor === $extra['conversion_factor'] ? $existing : null;
            $savedUnits[] = $this->saveUnit($product, $existing, [
                'label' => $extra['label'],
                'unit' => $extra['unit'],
                'conversion_factor' => $extra['conversion_factor'],
                'is_default' => false,
                'sort_order' => $position + 1,
            ], $extra);
        }

        ProductUnit::query()
            ->where('product_id', $product->id)
            ->whereNotIn('id', array_column($savedUnits, 'id'))
            ->update(['is_active' => false]);

        $latest = ConsignmentTerm::query()->where('product_id', $product->id)->latest('id')->first();

        if ($latest
            && $latest->scheme === $prices['scheme']
            && (float) $latest->value === (float) $prices['value']
            && ($latest->price_list['units'] ?? null) == $savedUnits) {
            return;
        }

        ConsignmentTerm::create([
            'cooperative_id' => $product->cooperative_id,
            'product_id' => $product->id,
            'scheme' => $prices['scheme'],
            'value' => $prices['value'],
            'selling_price' => $prices['selling_price'],
            'member_selling_price' => $prices['member_selling_price'],
            'price_list' => ['units' => $savedUnits],
            'effective_from' => now(),
            'changed_by' => $actor->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $prices
     * @return array<string, mixed> Salinan untuk riwayat harga.
     */
    private function saveUnit(Product $product, ?ProductUnit $unit, array $attributes, array $prices): array
    {
        $unit ??= new ProductUnit(['product_id' => $product->id, 'cooperative_id' => $product->cooperative_id]);
        $unit->fill([
            ...$attributes,
            'selling_price' => $prices['selling_price'],
            'member_selling_price' => $prices['member_selling_price'],
            'is_active' => true,
        ])->save();

        $unit->tiers()->delete();
        $unit->tiers()->createMany($prices['tiers']);

        return [
            'id' => $unit->id,
            'label' => $unit->label,
            'conversion_factor' => $unit->conversion_factor,
            'selling_price' => $prices['selling_price'],
            'member_selling_price' => $prices['member_selling_price'],
            'tiers' => $prices['tiers'],
        ];
    }

    private function lock(Product $product): Product
    {
        $product = Product::query()->consigned()->whereKey($product->id)->lockForUpdate()->first()
            ?? throw new RuntimeException('Barang titipan tidak ditemukan.');
        $this->access->assertEnabled((int) $product->cooperative_id);

        return $product;
    }

    private function assertBarcodeIsFree(int $cooperativeId, ?string $barcode, ?int $exceptProductId = null): void
    {
        if ($barcode === null) {
            return;
        }

        $owner = Product::withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('barcode', $barcode)
            ->when($exceptProductId, fn ($query) => $query->whereKeyNot($exceptProductId))
            ->first(['id', 'name']);

        if ($owner) {
            throw new RuntimeException("Barcode {$barcode} sudah dipakai {$owner->name}. Kosongkan barcodenya supaya aplikasi membuat kode baru untuk barang ini.");
        }
    }

    /** @param  array<string, mixed>  $data */
    private function category(array $data): ConsignmentCategory
    {
        $category = $data['category'] ?? null;

        return $category instanceof ConsignmentCategory
            ? $category
            : ConsignmentCategory::tryFrom((string) $category) ?? throw new RuntimeException('Pilih jenis barang dulu.');
    }

    /** @param  array<string, mixed>  $data */
    private function name(array $data): string
    {
        return $this->text($data['name'] ?? null, 255) ?? throw new RuntimeException('Nama barang belum diisi.');
    }

    /** @param  array<string, mixed>  $data */
    private function alertDays(array $data, ConsignmentCategory $category): int
    {
        $days = $data['expiry_alert_days'] ?? null;

        return is_numeric($days) ? max(0, min(365, (int) $days)) : $category->defaultAlertDays();
    }

    private function price(mixed $value, string $label): float
    {
        if (! is_numeric($value) || (float) $value <= 0) {
            throw new RuntimeException("{$label} belum diisi.");
        }

        return round((float) $value);
    }

    private function text(mixed $value, int $limit): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, $limit);
    }

    private function lower(string $label): string
    {
        return mb_strtolower(mb_substr($label, 0, 1)).mb_substr($label, 1);
    }
}
