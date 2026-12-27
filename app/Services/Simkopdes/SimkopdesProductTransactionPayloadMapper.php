<?php

namespace App\Services\Simkopdes;

use App\Models\Cooperative;
use App\Models\Product;
use App\Support\ConsignmentQuantity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SimkopdesProductTransactionPayloadMapper
{
    /**
     * PDF §10 — daily product transaction report (plaintext before encrypt).
     *
     * Agregasi per produk dari POS yang sudah selesai (completed) pada rentang tanggal.
     *
     * @return array{nikop: string, periode_transaksi_mulai: string, periode_transaksi_akhir: string, laporan_transaksi: list<array<string, mixed>>}|null
     */
    public function productTransaction(Cooperative $cooperative, Carbon $start, Carbon $end): ?array
    {
        $nikop = trim((string) $cooperative->nik);
        if ($nikop === '') {
            return null;
        }

        $rows = $this->aggregateRows($cooperative, $start, $end);
        if ($rows === []) {
            return null;
        }

        return [
            'nikop' => $nikop,
            'periode_transaksi_mulai' => $start->toDateString(),
            'periode_transaksi_akhir' => $end->toDateString(),
            'laporan_transaksi' => $rows,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function aggregateRows(Cooperative $cooperative, Carbon $start, Carbon $end): array
    {
        $fallbackCode = (string) config('simkopdes.fallback_unmapped_product_code', 'SKU999999999');

        $aggregates = DB::table('pos_transaction_details as d')
            ->join('pos_transactions as t', 't.id', '=', 'd.pos_transaction_id')
            ->where('t.cooperative_id', $cooperative->id)
            ->where('t.status', 'completed')
            ->whereNull('t.deleted_at')
            ->whereBetween('t.transaction_date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('d.product_id')
            ->selectRaw('d.product_id as product_id')
            ->selectRaw('SUM(d.subtotal) as nilai')
            ->selectRaw('SUM(d.quantity * COALESCE(NULLIF(d.conversion_factor, 0), 1)) as volume')
            ->selectRaw('MAX(t.created_at) as last_at')
            ->selectRaw('MAX(d.product_name) as product_name')
            ->selectRaw('MAX(d.sku) as sku')
            ->get();

        if ($aggregates->isEmpty()) {
            return [];
        }

        $productIds = $aggregates
            ->pluck('product_id')
            ->filter(fn ($id) => $id !== null)
            ->all();

        $products = $productIds === []
            ? collect()
            : Product::withTrashed()->whereIn('id', $productIds)->get()->keyBy('id');

        $rows = [];

        foreach ($aggregates as $aggregate) {
            $product = $aggregate->product_id !== null
                ? $products->get($aggregate->product_id)
                : null;

            $standardCode = trim((string) ($product?->simkopdes_product_code ?? ''));
            $internalCode = trim((string) ($product?->barcode ?? $aggregate->sku ?? ''));
            $internalName = trim((string) ($product?->name ?? $aggregate->product_name ?? ''));

            $rows[] = [
                'kode_produk_terstandarisasi' => $standardCode !== '' ? $standardCode : $fallbackCode,
                'nilai_transaksi_produk' => (int) round((float) $aggregate->nilai),
                // Barang timbangan disimpan dalam gram, dilaporkan dalam kg (bilangan bulat, paling sedikit 1).
                'volume_transaksi_produk' => $product?->is_weighed
                    ? max(1, (int) round(ConsignmentQuantity::toPriceUnits($product, (int) $aggregate->volume)))
                    : (int) $aggregate->volume,
                'internal_tp_kode_produk' => $internalCode,
                'internal_tp_nama_produk' => $internalName,
                'tanggal_transaksi' => Carbon::parse((string) $aggregate->last_at)->format('Y-m-d H:i:s'),
            ];
        }

        return $rows;
    }
}
