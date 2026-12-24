<?php

namespace App\Exports;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Kartu stok satu produk, mengikuti filter tanggal dan jenis yang sedang tampil di tabel.
 */
class StockCardExport implements FromCollection, WithHeadings, WithMapping, WithTitle
{
    /** @param  Builder<StockMovement>  $query */
    public function __construct(private readonly Product $product, private readonly Builder $query) {}

    public function collection(): Collection
    {
        return $this->query->with('reference')->reorder()->orderBy('occurred_at')->orderBy('id')->get();
    }

    public function headings(): array
    {
        return ['Waktu', 'Jenis', 'Referensi', 'Masuk', 'Keluar', 'Sisa', 'Pelaku', 'Catatan', 'Tanggal Beli'];
    }

    /** @param  StockMovement  $row */
    public function map($row): array
    {
        return [
            $row->occurred_at?->format('d/m/Y H:i:s'),
            $row->typeLabel(),
            $row->reference_number,
            $row->quantityIn() ?: null,
            $row->quantityOut() ?: null,
            $row->balance_after,
            $row->actor_name,
            $row->note,
            $row->purchaseDate(),
        ];
    }

    public function title(): string
    {
        return mb_substr('Kartu Stok '.$this->product->name, 0, 31);
    }
}
