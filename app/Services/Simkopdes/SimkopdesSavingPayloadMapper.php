<?php

namespace App\Services\Simkopdes;

use App\Models\SavingTransaction;

final class SimkopdesSavingPayloadMapper
{
    /**
     * PDF §11 — cooperative saving report (plaintext before encrypt).
     *
     * @return array{nikop: string, tanggal_pengiriman: string, pembayaran_simpanan: list<array<string, mixed>>}|null
     */
    public function cooperativeSaving(SavingTransaction $transaction): ?array
    {
        $payment = $this->paymentRow($transaction);
        if ($payment === null) {
            return null;
        }

        $transaction->loadMissing('cooperative');
        $nikop = trim((string) $transaction->cooperative?->nik);
        if ($nikop === '') {
            return null;
        }

        return [
            'nikop' => $nikop,
            'tanggal_pengiriman' => $this->resolveTanggalPengiriman($transaction),
            'pembayaran_simpanan' => [$payment],
        ];
    }

    /**
     * @return array{nik: string, periode: string, nominal_pembayaran: int, type_simpanan: string}|null
     */
    public function paymentRow(SavingTransaction $transaction): ?array
    {
        if ($transaction->confirmation_status !== 'confirmed') {
            return null;
        }

        if (! in_array($transaction->transaction_type, ['pokok', 'wajib', 'sukarela'], true)) {
            return null;
        }

        $transaction->loadMissing([
            'savingAccount.member',
            'savingAccount.savingType',
            'savingObligation',
        ]);

        $nik = trim((string) $transaction->savingAccount?->member?->nik);
        if ($nik === '') {
            return null;
        }

        $typeSimpanan = $this->resolveTypeSimpanan($transaction);
        if ($typeSimpanan === null) {
            return null;
        }

        return [
            'nik' => $nik,
            'periode' => $this->resolvePeriode($transaction, $typeSimpanan),
            'nominal_pembayaran' => (int) round((float) $transaction->amount),
            'type_simpanan' => $typeSimpanan,
        ];
    }

    private function resolveTypeSimpanan(SavingTransaction $transaction): ?string
    {
        return match ($transaction->transaction_type) {
            'pokok' => 'Simpanan Pokok',
            'wajib' => 'Simpanan Wajib',
            'sukarela' => 'Simpanan Sukarela',
            default => $this->typeSimpananFromSavingTypeName(
                (string) ($transaction->savingAccount?->savingType?->name ?? ''),
            ),
        };
    }

    private function typeSimpananFromSavingTypeName(string $name): ?string
    {
        $normalized = strtolower($name);

        if (str_contains($normalized, 'pokok')) {
            return 'Simpanan Pokok';
        }

        if (str_contains($normalized, 'wajib')) {
            return 'Simpanan Wajib';
        }

        if (str_contains($normalized, 'sukarela')) {
            return 'Simpanan Sukarela';
        }

        return null;
    }

    private function resolvePeriode(SavingTransaction $transaction, string $typeSimpanan): string
    {
        if ($typeSimpanan === 'Simpanan Pokok') {
            return '';
        }

        $obligation = $transaction->savingObligation;
        if ($obligation !== null && $obligation->period_year && $obligation->period_month) {
            return sprintf(
                '%04d-%02d',
                (int) $obligation->period_year,
                (int) $obligation->period_month,
            );
        }

        $transactionDate = $transaction->transaction_date;
        if ($transactionDate !== null) {
            return $transactionDate->format('Y-m');
        }

        return now()->format('Y-m');
    }

    private function resolveTanggalPengiriman(SavingTransaction $transaction): string
    {
        $transactionDate = $transaction->transaction_date;

        if ($transactionDate !== null) {
            return $transactionDate->format('Y-m-d');
        }

        return '';
    }
}
