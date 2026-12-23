<?php

namespace App\Services;

use App\Models\PosShift;

/**
 * Menyusun rekap tutup kasir sebagai baris teks untuk printer thermal 58 mm (32 karakter).
 * Dipakai cetak Bluetooth: dikirim ke browser lalu diteruskan ke printer.
 */
class PosShiftReportBuilder
{
    public const LINE_WIDTH = 32;

    /**
     * @return array{title: string, store: string, lines: list<string>}
     */
    public function build(PosShift $shift): array
    {
        $shift->loadMissing(['store', 'cashier', 'closer']);

        /** @var array<string, mixed> $summary */
        $summary = $shift->closing_summary ?? app(PosShiftService::class)->summarize($shift);
        $separator = str_repeat('-', self::LINE_WIDTH);

        $lines = [
            $this->row('Kasir', (string) ($shift->cashier?->name ?? '-')),
            $this->row('Dibuka', $shift->opened_at->format('d/m/Y H:i')),
            $this->row('Ditutup', $shift->closed_at?->format('d/m/Y H:i') ?? '-'),
        ];

        if ($shift->closer && $shift->closed_by !== $shift->cashier_id) {
            $lines[] = $this->row('Ditutup oleh', (string) $shift->closer->name);
        }

        $lines[] = $separator;
        $lines[] = $this->row('Transaksi', (string) ($summary['transaction_count'] ?? 0));

        if (($summary['refunded_count'] ?? 0) > 0) {
            $lines[] = $this->row('Retur', (string) $summary['refunded_count']);
        }

        $lines[] = $this->row('Penjualan', $this->money($summary['gross_sales'] ?? 0));

        if (($summary['discount_total'] ?? 0) > 0) {
            $lines[] = $this->row('Diskon', $this->money($summary['discount_total']));
        }

        if (($summary['credit_sales'] ?? 0) > 0) {
            $lines[] = $this->row('Kredit anggota', $this->money($summary['credit_sales']));
        }

        if (($summary['payment_methods'] ?? []) !== []) {
            $lines[] = $separator;
            $lines[] = 'Per metode bayar';

            foreach ($summary['payment_methods'] as $method) {
                $lines[] = $this->row("{$method['name']} ({$method['count']})", $this->money($method['total']));
            }
        }

        $lines[] = $separator;
        $lines[] = $this->row('Modal awal', $this->money($summary['opening_cash'] ?? $shift->opening_cash));
        $lines[] = $this->row('Penjualan tunai', $this->money($summary['cash_sales'] ?? 0));
        if (($summary['cash_refunds'] ?? 0) > 0) {
            $lines[] = $this->row('Retur shift lain', $this->money(-$summary['cash_refunds'], signed: true));
        }

        if (($summary['receivable_cash_payments'] ?? 0) > 0) {
            $lines[] = $this->row('Pelunasan kredit', $this->money($summary['receivable_cash_payments']));
        }

        if (($summary['receivable_cash_refunds'] ?? 0) > 0) {
            $lines[] = $this->row('Kembali bayar', $this->money(-$summary['receivable_cash_refunds'], signed: true));
        }

        $lines[] = $this->row('Uang seharusnya', $this->money($shift->expected_cash ?? $summary['expected_cash'] ?? 0));

        if ($shift->counted_cash !== null) {
            $lines[] = $this->row('Uang dihitung', $this->money($shift->counted_cash));
            $lines[] = $this->row('Selisih', $this->money($shift->cash_difference ?? 0, signed: true));
        }

        if (filled($shift->closing_note)) {
            $lines[] = $separator;
            $lines[] = 'Catatan:';
            array_push($lines, ...explode("\n", wordwrap((string) $shift->closing_note, self::LINE_WIDTH, "\n", true)));
        }

        $lines[] = $separator;
        $lines[] = '';
        $lines[] = $this->row('Kasir', 'Penerima');
        $lines[] = '';
        $lines[] = '';
        $lines[] = $this->row('(..........)', '(..........)');

        return [
            'title' => 'REKAP TUTUP KASIR',
            'store' => (string) ($shift->store?->name ?? ''),
            'lines' => $lines,
        ];
    }

    /** Label rata kiri dan nilai rata kanan dalam satu baris; label dipotong bila terlalu panjang. */
    protected function row(string $label, string $value): string
    {
        $labelWidth = max(1, self::LINE_WIDTH - mb_strlen($value) - 1);
        $label = mb_strimwidth($label, 0, $labelWidth);

        return $label.str_repeat(' ', max(1, self::LINE_WIDTH - mb_strlen($label) - mb_strlen($value))).$value;
    }

    protected function money(float|int|string|null $amount, bool $signed = false): string
    {
        $amount = round((float) $amount);
        $formatted = number_format(abs($amount), 0, ',', '.');

        if ($amount < 0) {
            return '-'.$formatted;
        }

        return ($signed && $amount > 0 ? '+' : '').$formatted;
    }
}
