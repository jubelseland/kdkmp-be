<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Loan;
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

    public function complete(Loan $loan, ?string $notes = null): Loan
    {
        return DB::transaction(function () use ($loan, $notes): Loan {
            $loan = Loan::query()->lockForUpdate()->findOrFail($loan->id);

            if ($loan->status !== 'active') {
                throw new RuntimeException('Hanya pinjaman aktif yang dapat diselesaikan.');
            }

            $loan->update([
                'status' => 'completed',
                'notes' => $notes,
            ]);

            $loan->loanSchedules()
                ->where('status', 'pending')
                ->update([
                    'status' => 'paid',
                    'paid_amount' => DB::raw('total_amount'),
                    'remaining_amount' => 0,
                    'paid_date' => now(),
                ]);

            return $loan->refresh();
        });
    }
}
