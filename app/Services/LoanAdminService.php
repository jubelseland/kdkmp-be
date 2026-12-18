<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Loan;
use App\Services\Settlement\LoanPaymentSettlementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LoanAdminService
{
    public function approve(Loan $loan): Loan
    {
        $loan->refresh();

        if ($loan->status !== 'pending') {
            throw new RuntimeException('Hanya pinjaman berstatus pending yang dapat disetujui.');
        }

        $loan->update([
            'status' => 'approved',
            'approval_date' => now(),
        ]);

        return $loan->refresh();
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
