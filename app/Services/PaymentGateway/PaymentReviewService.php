<?php

namespace App\Services\PaymentGateway;

use App\Helpers\Money;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewaySession;
use App\Models\ProgramObligation;
use App\Models\ProgramTransaction;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\User;
use App\Repositories\ProgramRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Tindak lanjut admin koperasi atas pembayaran BTN yang masuk antrean tinjau
 * (callback terlambat / trxId tidak dikenal).
 */
class PaymentReviewService
{
    public function __construct(
        protected PaymentGatewayProcessor $processor,
        protected ProgramRepository $programRepository,
    ) {}

    /**
     * Settle ulang hanya untuk simpanan, program, dan pinjaman. Order tidak bisa karena stoknya sudah dilepas.
     */
    public function canSettle(PaymentGatewayCallbackEvent $event): bool
    {
        $payable = $event->session?->payable;

        return $event->needsReview()
            && $event->session?->status !== PaymentGatewaySession::STATUS_PAID
            && (string) $event->session?->external_trx_id === (string) $event->external_trx_id
            && ($payable instanceof SavingTransaction || $payable instanceof ProgramTransaction || $payable instanceof LoanPayment);
    }

    /**
     * Aktifkan ulang transaksi yang dibatalkan lalu settle dengan dana yang sudah diterima BTN.
     *
     * @throws RuntimeException jika tidak bisa di-settle (mis. tagihan sudah dibayar lewat transaksi lain)
     */
    public function settle(PaymentGatewayCallbackEvent $event, User $reviewer, ?string $notes = null): void
    {
        if (! $this->canSettle($event)) {
            throw new RuntimeException('Pembayaran ini tidak bisa di-settle ulang. Gunakan Tandai Sudah Direfund atau Tutup.');
        }

        DB::transaction(function () use ($event, $reviewer, $notes): void {
            /** @var PaymentGatewayCallbackEvent $lockedEvent */
            $lockedEvent = PaymentGatewayCallbackEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if (! $lockedEvent->needsReview()) {
                throw new RuntimeException('Pembayaran ini sudah ditindaklanjuti.');
            }

            $session = $lockedEvent->session;
            $payable = $session->payable;
            $paidAmount = (string) data_get($lockedEvent->payload, 'paidAmount.value', '');

            if (! Money::amountsMatch($session->amount, $paidAmount)) {
                throw new RuntimeException('Nominal pembayaran tidak sesuai dengan tagihan.');
            }

            $this->assertNotPaidElsewhere($payable, $session);
            $this->reopen($payable, $session);

            $result = $this->processor->processPaidSession($session, $paidAmount, $lockedEvent->payload ?? [], allowEndedSession: true);

            if (! ($result['success'] ?? false)) {
                throw new RuntimeException('Settlement gagal: '.($result['error'] ?? 'unknown'));
            }

            $this->closeReview($lockedEvent, PaymentGatewayCallbackEvent::REVIEW_SETTLED, $reviewer, $notes);
        });
    }

    public function markRefunded(PaymentGatewayCallbackEvent $event, User $reviewer, string $notes): void
    {
        $this->resolveWithoutSettlement($event, PaymentGatewayCallbackEvent::REVIEW_REFUNDED, $reviewer, $notes);
    }

    public function dismiss(PaymentGatewayCallbackEvent $event, User $reviewer, string $notes): void
    {
        $this->resolveWithoutSettlement($event, PaymentGatewayCallbackEvent::REVIEW_DISMISSED, $reviewer, $notes);
    }

    private function resolveWithoutSettlement(PaymentGatewayCallbackEvent $event, string $status, User $reviewer, string $notes): void
    {
        DB::transaction(function () use ($event, $status, $reviewer, $notes): void {
            $lockedEvent = PaymentGatewayCallbackEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();

            if (! $lockedEvent->needsReview()) {
                throw new RuntimeException('Pembayaran ini sudah ditindaklanjuti.');
            }

            $this->closeReview($lockedEvent, $status, $reviewer, $notes);
        });
    }

    private function closeReview(PaymentGatewayCallbackEvent $event, string $status, User $reviewer, ?string $notes): void
    {
        $event->update([
            'review_status' => $status,
            'review_notes' => $notes,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
        ]);
    }

    /**
     * Cegah tagihan terbayar dua kali bila anggota sudah membayar ulang lewat transaksi lain.
     */
    private function assertNotPaidElsewhere(Model $payable, PaymentGatewaySession $session): void
    {
        $alreadyPaid = match (true) {
            $payable instanceof SavingTransaction => $this->savingTransactionsOf($payable, $session)
                ->contains(fn (SavingTransaction $transaction): bool => $this->isSavingObligationPaidElsewhere($transaction)),
            $payable instanceof ProgramTransaction => $this->isProgramObligationPaidElsewhere($payable),
            $payable instanceof LoanPayment => $this->isLoanScheduleSettled($payable),
            default => true,
        };

        if ($alreadyPaid) {
            throw new RuntimeException('Tagihan sudah dibayar lewat transaksi lain. Gunakan Tandai Sudah Direfund.');
        }
    }

    /**
     * Transaksi utama beserta sibling (bayar beberapa kewajiban simpanan sekaligus).
     *
     * @return Collection<int, SavingTransaction>
     */
    private function savingTransactionsOf(SavingTransaction $transaction, PaymentGatewaySession $session): Collection
    {
        $siblingIds = array_map('intval', (array) data_get($session->request_payload, 'sibling_payable_ids', []));

        return SavingTransaction::query()->whereKey([$transaction->id, ...$siblingIds])->get();
    }

    private function isSavingObligationPaidElsewhere(SavingTransaction $transaction): bool
    {
        if (! $transaction->saving_obligation_id) {
            return false;
        }

        $obligation = SavingObligation::query()->find($transaction->saving_obligation_id);

        return $obligation?->status === 'paid'
            || SavingTransaction::query()
                ->where('saving_obligation_id', $transaction->saving_obligation_id)
                ->whereKeyNot($transaction->id)
                ->whereIn('confirmation_status', ['pending', 'confirmed'])
                ->exists();
    }

    private function isProgramObligationPaidElsewhere(ProgramTransaction $transaction): bool
    {
        if (! $transaction->program_obligation_id) {
            return false;
        }

        $obligation = ProgramObligation::query()->find($transaction->program_obligation_id);
        $covered = $this->programRepository->sumCoveredObligationAmount((int) $transaction->program_obligation_id);

        return $obligation === null || $covered + (float) $transaction->amount > (float) $obligation->obligated_amount;
    }

    private function isLoanScheduleSettled(LoanPayment $payment): bool
    {
        $schedule = LoanSchedule::query()->find($payment->loan_schedule_id);

        return $schedule === null || $schedule->status === 'paid' || (float) $schedule->remaining_amount <= 0;
    }

    private function reopen(Model $payable, PaymentGatewaySession $session): void
    {
        match (true) {
            $payable instanceof SavingTransaction => SavingTransaction::query()
                ->whereKey([$payable->id, ...array_map('intval', (array) data_get($session->request_payload, 'sibling_payable_ids', []))])
                ->whereIn('confirmation_status', ['cancelled', 'rejected'])
                ->update(['confirmation_status' => 'pending', 'rejection_reason' => null, 'gateway_cancelled_at' => null]),
            $payable instanceof ProgramTransaction => $payable->newQuery()->whereKey($payable->id)
                ->where('confirmation_status', 'cancelled')
                ->update(['confirmation_status' => 'pending', 'rejection_reason' => null, 'gateway_cancelled_at' => null]),
            $payable instanceof LoanPayment => $payable->newQuery()->whereKey($payable->id)
                ->where('status', 'cancelled')
                ->update(['status' => 'pending', 'gateway_cancelled_at' => null]),
            default => null,
        };
    }
}
