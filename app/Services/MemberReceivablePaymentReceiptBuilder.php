<?php

namespace App\Services;

use App\Models\MemberReceivablePayment;

/**
 * Bukti pelunasan piutang anggota untuk printer thermal 58 mm, memakai format baris rekap tutup kasir.
 */
class MemberReceivablePaymentReceiptBuilder extends PosShiftReportBuilder
{
    /**
     * @return array{title: string, store: string, lines: list<string>}
     */
    public function buildFor(MemberReceivablePayment $payment): array
    {
        $payment->loadMissing(['member', 'receiver', 'allocations.receivable.posTransaction', 'allocations.receivable.store']);
        $separator = str_repeat('-', self::LINE_WIDTH);
        $method = MemberReceivablePayment::methodLabels()[$payment->method] ?? $payment->method;

        $lines = [
            $this->row('No.', $payment->payment_number),
            $this->row('Tanggal', $payment->paid_at->format('d/m/Y H:i')),
            $this->row('Anggota', (string) ($payment->member?->full_name ?? '-')),
            $this->row('No. anggota', (string) ($payment->member?->member_number ?? '-')),
            $this->row('Metode', $method),
            $separator,
        ];

        foreach ($payment->allocations->whereNull('released_at') as $allocation) {
            $lines[] = $this->row(
                (string) ($allocation->receivable?->posTransaction?->transaction_number ?? 'Tagihan'),
                $this->money($allocation->amount),
            );
        }

        $lines[] = $separator;
        $lines[] = $this->row('Dibayar', $this->money($payment->amount));
        $lines[] = $this->row('Sisa piutang', $this->money(app(MemberCreditService::class)->outstandingTotal((int) $payment->member_id)));

        if ($payment->status !== MemberReceivablePayment::STATUS_CONFIRMED) {
            $lines[] = $separator;
            $lines[] = strtoupper(MemberReceivablePayment::statusLabels()[$payment->status] ?? $payment->status);
        }

        $lines[] = $separator;
        $lines[] = '';
        $lines[] = $this->row('Anggota', 'Petugas');
        $lines[] = '';
        $lines[] = '';
        $lines[] = $this->row('(..........)', '('.mb_strimwidth((string) ($payment->receiver?->name ?? '..........'), 0, 12).')');

        $store = $payment->allocations->first()?->receivable?->store?->name;

        return [
            'title' => 'BUKTI PELUNASAN KREDIT',
            'store' => (string) ($store ?? ''),
            'lines' => $lines,
        ];
    }
}
