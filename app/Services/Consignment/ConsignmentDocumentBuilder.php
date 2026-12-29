<?php

declare(strict_types=1);

namespace App\Services\Consignment;

use App\Enums\ConsignmentCategory;
use App\Enums\ConsignmentScheme;
use App\Models\ConsignmentReceipt;
use App\Models\ConsignmentSettlement;
use App\Models\Product;
use App\Services\PosShiftReportBuilder;
use App\Support\ConsignmentQuantity;

/** Nota titip, bukti bayar penitip, dan label barang untuk printer thermal 58 mm. */
class ConsignmentDocumentBuilder extends PosShiftReportBuilder
{
    /**
     * Nota titip, dicetak dua lembar: untuk penitip dan untuk toko.
     *
     * @return array{title: string, store: string, lines: list<string>, copies: int}
     */
    public function receipt(ConsignmentReceipt $receipt): array
    {
        $receipt->loadMissing(['store', 'supplier.member', 'receiver', 'items.product']);
        $lines = [
            $this->row('No.', $receipt->receipt_number),
            $this->row('Tanggal', $receipt->received_at->format('d/m/Y H:i')),
            $this->row('Penitip', (string) $receipt->supplier?->name),
            $this->row('No. anggota', $receipt->supplier?->isMember() ? (string) $receipt->supplier->member->member_number : 'Bukan anggota'),
            $this->separator(),
        ];

        foreach ($receipt->items as $item) {
            array_push(
                $lines,
                ...$this->wrap((string) $item->product->name),
                ...[
                    $this->row('  Jumlah', ConsignmentQuantity::format($item->product, $item->quantity)),
                    $this->row('  Harga jual', $this->money($item->selling_price)),
                    ...($item->scheme === ConsignmentScheme::Margin ? [] : [$this->row('  '.$item->scheme->label(), str_replace('Komisi ', '', $item->scheme->describe((float) $item->scheme_value)))]),
                    $this->row('  Bagian penitip', $this->money($item->payable_per_unit).'/'.ConsignmentQuantity::unitLabel($item->product)),
                    $this->row('  Kedaluwarsa', $item->expires_on?->format('d/m/Y') ?? '-'),
                ],
            );
        }

        $rules = [
            'Kedaluwarsa atau rusak wajar ditanggung penitip.',
            'Hilang atau rusak karena toko diganti koperasi sebesar hak penitip.',
            'Barang yang tidak diambil: makanan basah sampai toko tutup, lainnya '.ConsignmentCategory::PICKUP_DAYS.' hari sejak diberi tahu, lalu boleh dikeluarkan tanpa ganti rugi.',
            'Hak dibayar setelah sisa barang dihitung.',
        ];

        $lines[] = $this->separator();
        $lines[] = 'Aturan titip:';

        foreach ($rules as $rule) {
            array_push($lines, ...$this->wrap('- '.$rule));
        }

        if ($receipt->isCancelled()) {
            array_push($lines, $this->separator(), 'DIBATALKAN', ...$this->wrap((string) $receipt->cancel_reason));
        }

        return $this->document('NOTA TITIP BARANG', (string) $receipt->store?->name, [
            ...$lines,
            ...$this->signatures('Penitip', 'Petugas', (string) $receipt->receiver?->name),
        ], 2);
    }

    /** @return array{title: string, store: string, lines: list<string>, copies: int} */
    public function settlement(ConsignmentSettlement $settlement): array
    {
        $settlement->loadMissing(['cooperative', 'supplier', 'payer']);
        $lines = [
            $this->row('No.', $settlement->settlement_number),
            $this->row('Tanggal', $settlement->paid_at->format('d/m/Y H:i')),
            $this->row('Penitip', (string) $settlement->supplier?->name),
        ];

        if (filled($settlement->representative_name)) {
            $lines[] = $this->row('Diwakili', $settlement->representative_name);
        }

        $lines[] = $this->separator();

        foreach ($settlement->lines['items'] ?? [] as $item) {
            array_push($lines, ...$this->wrap((string) $item['name']));

            foreach ([
                ['Terjual', 'sold_quantity', 'sold_amount', 1],
                ['Ganti rugi', 'compensation_quantity', 'compensation_amount', 1],
                ['Potongan', 'deduction_quantity', 'deduction_amount', -1],
            ] as [$label, $quantity, $amount, $sign]) {
                if ($item[$quantity] || $item[$amount]) {
                    $lines[] = $this->row("  {$label} ".$this->quantity($item, $item[$quantity]), $this->money($sign * $item[$amount]));
                }
            }

            // Sebab tiap selisih ditulis, supaya penitip dan toko tidak berbeda pendapat kemudian.
            foreach ([
                'lost_quantity' => 'Hilang',
                'store_damaged_quantity' => 'Rusak krn toko',
                'expired_quantity' => 'Kedaluwarsa',
                'damaged_quantity' => 'Rusak wajar',
                'surplus_quantity' => 'Kelebihan di rak',
                'returned_quantity' => 'Dikembalikan',
            ] as $key => $label) {
                if ($item[$key]) {
                    $lines[] = $this->row("  {$label}", $this->quantity($item, $item[$key]));
                }
            }
        }

        $lines[] = $this->separator();
        $lines[] = $this->row('Terjual', $this->money($settlement->sold_amount));

        if ((float) $settlement->compensation_amount > 0) {
            $lines[] = $this->row('Ganti rugi', $this->money($settlement->compensation_amount));
        }

        if ((float) $settlement->deduction_amount > 0) {
            $lines[] = $this->row('Potongan', $this->money(-(float) $settlement->deduction_amount));
        }

        $lines[] = $this->row('DIBAYAR', $this->money($settlement->amount));
        $lines[] = $this->row('Cara bayar', $settlement->methodLabel());

        if (filled($settlement->reference)) {
            $lines[] = $this->row('No. bukti', $settlement->reference);
        }

        if ($settlement->isCancelled()) {
            array_push($lines, $this->separator(), 'DIBATALKAN', ...$this->wrap((string) $settlement->cancel_reason));
        }

        return $this->document('BUKTI BAYAR PENITIP', (string) $settlement->cooperative?->name, [
            ...$lines,
            ...$this->signatures('Penerima', 'Bendahara', (string) $settlement->payer?->name),
        ], 1);
    }

    /**
     * Label per barang di nota ini. Barang timbangan cukup satu label rak.
     *
     * @return list<array{name: string, price: string, code: string, copies: int}>
     */
    public function labels(ConsignmentReceipt $receipt): array
    {
        $receipt->loadMissing('items.product');

        return $receipt->items->map(fn ($item): array => $this->label($item->product, $item->product->is_weighed ? 1 : $item->quantity))->values()->all();
    }

    /** @return array{name: string, price: string, code: string, copies: int} */
    public function label(Product $product, int $copies = 1): array
    {
        return [
            'name' => mb_strimwidth((string) $product->name, 0, self::LINE_WIDTH),
            'price' => 'Rp'.$this->money($product->selling_price).($product->is_weighed ? '/kg' : ''),
            'code' => (string) $product->barcode,
            'copies' => max(1, min(200, $copies)),
        ];
    }

    /**
     * @param  list<string>  $lines
     * @return array{title: string, store: string, lines: list<string>, copies: int}
     */
    private function document(string $title, string $store, array $lines, int $copies): array
    {
        return ['title' => $title, 'store' => $store, 'lines' => $lines, 'copies' => $copies];
    }

    /** @return list<string> */
    private function signatures(string $left, string $right, string $rightName): array
    {
        return [
            $this->separator(),
            '',
            $this->row($left, $right),
            '',
            '',
            $this->row('(..........)', '('.mb_strimwidth($rightName !== '' ? $rightName : '..........', 0, 12).')'),
        ];
    }

    /** @param  array<string, mixed>  $item */
    private function quantity(array $item, int $quantity): string
    {
        return ConsignmentQuantity::format(new Product(['unit' => $item['unit'], 'is_weighed' => $item['is_weighed']]), $quantity);
    }

    /** @return list<string> */
    private function wrap(string $text): array
    {
        return explode("\n", wordwrap($text, self::LINE_WIDTH, "\n", true));
    }

    private function separator(): string
    {
        return str_repeat('-', self::LINE_WIDTH);
    }
}
