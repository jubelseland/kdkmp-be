<?php

namespace App\Exports;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Data produk sesuai tab, filter, dan pencarian yang sedang tampil. Judul kolomnya dikenali oleh impor produk.
 */
class ProductExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
{
    /** @param  Builder<Product>  $query */
    public function __construct(private readonly Builder $query) {}

    public function collection(): Collection
    {
        return $this->query->with(['categories', 'store'])->get();
    }

    public function headings(): array
    {
        return ['SKU', 'Barcode', 'Nama', 'Kategori', 'Satuan Dasar', 'Harga Beli', 'Harga Jual', 'Harga Anggota', 'Stok', 'Toko', 'Status'];
    }

    /** @param  Product  $row */
    public function map($row): array
    {
        return [
            $row->sku,
            $row->barcode,
            $row->name,
            $row->categories->pluck('name')->implode(', '),
            $row->unit,
            $row->purchase_price === null ? null : (float) $row->purchase_price,
            $row->selling_price === null ? null : (float) $row->selling_price,
            $row->member_selling_price === null ? null : (float) $row->member_selling_price,
            (int) $row->stock_quantity,
            $row->store?->name,
            $row->is_active ? 'Aktif' : 'Nonaktif',
        ];
    }

    /** Teks ditulis sebagai teks: angka nol di depan barcode tetap ada dan nama berawalan "=" tidak menjadi rumus. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'Produk';
    }
}
