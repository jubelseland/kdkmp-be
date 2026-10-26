<?php

namespace App\Services\PaymentGateway;

use App\Helpers\Money;
use App\Models\PaymentGatewayReconciliation;
use App\Models\PaymentGatewaySession;
use App\Services\PaymentGateway\Providers\Btn\BtnVaProvider;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Rekonsiliasi harian pembayaran VA BTN: laporan bank (/transfer-va/report) vs session lokal.
 *
 * Laporan BTN tidak memuat trxId, jadi baris dicocokkan lewat nomor VA + nominal + waktu bayar terdekat
 * (VA utama dipakai berulang untuk banyak tagihan).
 */
class BtnVaReconciliationService
{
    /** Toleransi tanggal (hari) untuk callback yang diproses melewati tengah malam. */
    private const DATE_TOLERANCE_DAYS = 1;

    public function __construct(
        protected BtnVaProvider $provider,
        protected PaymentGatewayProcessor $processor,
    ) {}

    public function reconcile(CarbonInterface $date): PaymentGatewayReconciliation
    {
        $day = $date->copy()->setTimezone(config('app.timezone'))->startOfDay();
        $report = $this->provider->report($day->toDateString(), $day->toDateString());

        if (! ($report['success'] ?? false)) {
            Log::error('BTN VA Reconciliation - Report failed', ['date' => $day->toDateString(), 'error' => $report['error'] ?? null]);

            return $this->store($day, [
                'status' => PaymentGatewayReconciliation::STATUS_FAILED,
                'error' => $report['error'] ?? 'Gagal mengambil laporan BTN.',
                'discrepancies' => [],
            ]);
        }

        $bankRows = collect($report['rows'] ?? []);
        $candidates = $this->settledCandidates($day);
        $usedSessionIds = [];
        $discrepancies = [];
        $matched = 0;

        foreach ($bankRows as $row) {
            $session = $this->closestMatch($candidates, $row, $usedSessionIds);

            if ($session) {
                $usedSessionIds[] = $session->id;
                $matched++;

                continue;
            }

            $discrepancies[] = $this->explainUnmatchedBankRow($row);
        }

        $localPaidOnDay = $candidates
            ->filter(fn (PaymentGatewaySession $session): bool => $session->isPaid() && $session->paid_at?->isSameDay($day))
            ->reject(fn (PaymentGatewaySession $session): bool => in_array($session->id, $usedSessionIds, true));

        foreach ($localPaidOnDay as $session) {
            $discrepancies[] = [
                'type' => PaymentGatewayReconciliation::ISSUE_MISSING_IN_BANK_REPORT,
                'virtual_account_no' => $session->external_order_id,
                'amount' => Money::formatBtnAmount($session->amount),
                'paid_at' => $session->paid_at?->toIso8601String(),
                'session_id' => $session->id,
                'cooperative_id' => $session->cooperative_id,
                'note' => 'Lunas di sistem tetapi tidak ada di laporan BTN.',
            ];
        }

        if ($discrepancies !== []) {
            Log::warning('BTN VA Reconciliation - Discrepancies found', [
                'date' => $day->toDateString(),
                'count' => count($discrepancies),
            ]);
        }

        return $this->store($day, [
            'status' => $discrepancies === [] ? PaymentGatewayReconciliation::STATUS_MATCHED : PaymentGatewayReconciliation::STATUS_DISCREPANCY,
            'bank_count' => $bankRows->count(),
            'local_count' => $candidates->filter(fn (PaymentGatewaySession $session): bool => ($session->paid_at ?? $session->updated_at)?->isSameDay($day) ?? false)->count(),
            'matched_count' => $matched,
            'discrepancy_count' => count($discrepancies),
            'discrepancies' => $discrepancies,
            'error' => null,
        ]);
    }

    /**
     * Session yang dianggap "uangnya sudah diterima": paid, atau masuk antrean tinjau (paid_after_expiry).
     *
     * @return Collection<int, PaymentGatewaySession>
     */
    private function settledCandidates(CarbonInterface $day): Collection
    {
        $from = $day->copy()->subDays(self::DATE_TOLERANCE_DAYS)->startOfDay();
        $until = $day->copy()->addDays(self::DATE_TOLERANCE_DAYS)->endOfDay();

        return PaymentGatewaySession::query()
            ->where('provider', 'btn')
            ->where('channel', 'virtual_account')
            ->where(function ($query) use ($from, $until): void {
                $query->where(fn ($paid) => $paid
                    ->where('status', PaymentGatewaySession::STATUS_PAID)
                    ->whereBetween('paid_at', [$from, $until]))
                    ->orWhere(fn ($review) => $review
                        ->where('provider_status', 'paid_after_expiry')
                        ->where('status', '!=', PaymentGatewaySession::STATUS_PAID)
                        ->whereBetween('updated_at', [$from, $until]));
            })
            ->get();
    }

    /**
     * @param  Collection<int, PaymentGatewaySession>  $candidates
     * @param  array<string, mixed>  $row
     * @param  list<int>  $usedSessionIds
     */
    private function closestMatch(Collection $candidates, array $row, array $usedSessionIds): ?PaymentGatewaySession
    {
        $bankPaidAt = $row['paid_at'] ?? null;

        return $candidates
            ->reject(fn (PaymentGatewaySession $session): bool => in_array($session->id, $usedSessionIds, true))
            ->filter(fn (PaymentGatewaySession $session): bool => (string) $session->external_order_id === $row['virtual_account_no']
                && Money::amountsMatch($session->amount, $this->bankPaidAmount($row)))
            ->sortBy(function (PaymentGatewaySession $session) use ($bankPaidAt): int {
                $localPaidAt = $session->paid_at ?? $session->updated_at;

                return $bankPaidAt && $localPaidAt ? abs($localPaidAt->diffInSeconds($bankPaidAt, false)) : PHP_INT_MAX;
            })
            ->first();
    }

    /**
     * Pembayaran ada di bank tetapi tidak ada session settled yang cocok. Bila ada session pending yang cocok,
     * cek ulang via inquiry agar langsung di-settle (callback & inquiry berkala terlewat).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function explainUnmatchedBankRow(array $row): array
    {
        $amount = $this->bankPaidAmount($row);
        $pendingSession = PaymentGatewaySession::query()
            ->pending()
            ->where('provider', 'btn')
            ->where('channel', 'virtual_account')
            ->where('external_order_id', $row['virtual_account_no'])
            ->get()
            ->first(fn (PaymentGatewaySession $session): bool => Money::amountsMatch($session->amount, $amount));

        $discrepancy = [
            'type' => PaymentGatewayReconciliation::ISSUE_UNMATCHED_BANK_PAYMENT,
            'virtual_account_no' => $row['virtual_account_no'],
            'amount' => $amount,
            'paid_at' => ($row['paid_at'] ?? null)?->toIso8601String(),
            'session_id' => null,
            'cooperative_id' => null,
            'note' => 'Lunas di BTN tetapi tidak ada tagihan yang cocok di sistem.',
        ];

        if (! $pendingSession) {
            return $discrepancy;
        }

        $result = $this->processor->inquireAndSettle($pendingSession);
        $settled = ($result['status'] ?? null) === PaymentGatewaySession::STATUS_PAID;

        return [
            ...$discrepancy,
            'type' => PaymentGatewayReconciliation::ISSUE_CALLBACK_MISSING,
            'session_id' => $pendingSession->id,
            'cooperative_id' => $pendingSession->cooperative_id,
            'resolved' => $settled,
            'note' => $settled
                ? 'Callback tidak diterima; sudah di-settle otomatis lewat inquiry saat rekonsiliasi.'
                : 'Callback tidak diterima dan inquiry belum berhasil men-settle: '.($result['error'] ?? 'status masih '.($result['status'] ?? 'pending')),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function bankPaidAmount(array $row): string
    {
        $paid = trim((string) ($row['paid_amount'] ?? ''));

        return is_numeric($paid) && (float) $paid > 0 ? $paid : (string) ($row['total_amount'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function store(CarbonInterface $day, array $attributes): PaymentGatewayReconciliation
    {
        return PaymentGatewayReconciliation::query()->updateOrCreate(
            ['provider' => 'btn', 'reconciliation_date' => $day->toDateString()],
            [...$attributes, 'reconciled_at' => now()],
        );
    }
}
