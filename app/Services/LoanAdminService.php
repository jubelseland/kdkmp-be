<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\LoanOperationException;
use App\Models\Loan;
use App\Services\Settlement\LoanPaymentSettlementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LoanAdminService
{
    /**
     * Setujui pengajuan, opsional dengan koreksi jumlah (hanya boleh turun dari yang diajukan).
     * Biaya dan total pinjaman dihitung ulang; bunga dan tenor tidak berubah.
     */
    public function approve(Loan $loan, ?float $approvedAmount = null, ?string $notes = null): Loan
    {
        return DB::transaction(function () use ($loan, $approvedAmount, $notes): Loan {
            $loan = Loan::query()->with(['loanType', 'member'])->lockForUpdate()->findOrFail($loan->id);

            if ($loan->status !== 'pending') {
                throw new RuntimeException('Hanya pinjaman berstatus pending yang dapat disetujui.');
            }

            $attributes = [
                'requested_amount' => $loan->requested_amount ?? $loan->amount,
                'status' => 'approved',
                'approval_date' => now(),
            ];

            if ($notes !== null && $notes !== '') {
                $attributes['notes'] = $notes;
            }

            if ($approvedAmount !== null && round($approvedAmount, 2) !== round((float) $loan->amount, 2)) {
                $this->assertApprovedAmountAllowed($loan, $approvedAmount);

                $attributes += app(LoanApplicationService::class)->amountDependentFields($loan, $approvedAmount);
            }

            $loan->update($attributes);

            return $loan->refresh();
        });
    }

    private function assertApprovedAmountAllowed(Loan $loan, float $approvedAmount): void
    {
        $requested = (float) ($loan->requested_amount ?? $loan->amount);
        $loanType = $loan->loanType;

        if ($approvedAmount <= 0 || $approvedAmount > $requested) {
            throw new RuntimeException('Jumlah disetujui harus lebih dari 0 dan tidak boleh melebihi jumlah yang diajukan (Rp '.number_format($requested, 0, ',', '.').').');
        }

        if ($approvedAmount < (float) $loanType->min_amount) {
            throw new RuntimeException('Jumlah disetujui tidak boleh di bawah minimum jenis pinjaman (Rp '.number_format((float) $loanType->min_amount, 0, ',', '.').').');
        }

        try {
            app(LoanApplicationService::class)->assertWithinSavingsLimit($loan->member, $approvedAmount, $loanType);
        } catch (LoanOperationException $e) {
            throw new RuntimeException($e->getMessage(), 0, $e);
        }
    }

    /**
     * @param  array{disbursement_date: string, disbursement_method?: string}  $data
     */
    public function disburse(Loan $loan, array $data): Loan
    {
        $loan->refresh();

        if ($loan->status !== 'approved') {
            throw new RuntimeException('Hanya pinjaman yang sudah disetujui yang dapat dicairkan.');
        }

        $loan->update([
            'status' => 'active',
            'disbursement_date' => $data['disbursement_date'],
            'disbursement_method' => $data['disbursement_method'] ?? 'cash',
        ]);

        // Schedule di-generate otomatis oleh observer saat status jadi active.

        return $loan->refresh();
    }

    /**
     * Pelunasan dipercepat: seluruh angsuran yang belum lunas (beserta sisa denda) dicatat
     * sebagai pembayaran terkonfirmasi sehingga kas, jurnal, dan riwayat pembayaran tetap utuh.
     *
     * @param  array{payment_date: string, payment_method_id: int, notes?: string|null}  $payment
     */
    public function complete(Loan $loan, array $payment, ?string $notes = null): Loan
    {
        return DB::transaction(function () use ($loan, $payment, $notes): Loan {
            $loan = Loan::query()->lockForUpdate()->findOrFail($loan->id);

            if (! in_array($loan->status, ['active', 'defaulted'], true)) {
                throw new RuntimeException('Hanya pinjaman aktif atau macet yang dapat dilunasi.');
            }

            $unpaidSchedules = $loan->loanSchedules()->where('status', '!=', 'paid')->get();

            if ($unpaidSchedules->isNotEmpty()) {
                app(LoanPaymentSettlementService::class)->markSchedulesPaid(
                    $unpaidSchedules,
                    [
                        'payment_date' => $payment['payment_date'],
                        'payment_method_id' => $payment['payment_method_id'],
                        'notes' => $payment['notes'] ?? 'Pelunasan dipercepat',
                    ],
                    Auth::id(),
                );
            }

            $loan->refresh();

            if ($loan->status !== 'completed') {
                $loan->update(['status' => 'completed']);
            }

            if ($notes !== null) {
                $loan->update(['notes' => $notes]);
            }

            return $loan->refresh();
        });
    }
}
