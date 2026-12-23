<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Loan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Kolektibilitas pinjaman: kualitas pinjaman, sisa pokok, penyisihan piutang (PPAP), dan rasio NPL.
 */
class LoanCollectibilityService
{
    /**
     * @return list<array{key: string, label: string, max_days_late: int|null, provision_rate: float|int}>
     */
    public function levels(): array
    {
        return array_values((array) config('loan.collectibility', []));
    }

    /**
     * Pinjaman berjalan yang masih punya angsuran belum lunas, lengkap dengan
     * jatuh tempo tertua (`oldest_unpaid_due_date`) dan sisa pokok (`outstanding_principal`).
     *
     * @return Builder<Loan>
     */
    public function openLoansQuery(int $cooperativeId): Builder
    {
        $unpaid = fn (Builder $query): Builder => $query->where('status', '!=', 'paid');

        return Loan::query()
            ->where('cooperative_id', $cooperativeId)
            ->whereIn('status', ['active', 'defaulted'])
            ->whereHas('loanSchedules', $unpaid)
            ->withMin(['loanSchedules as oldest_unpaid_due_date' => $unpaid], 'due_date')
            ->withSum(['loanSchedules as outstanding_principal' => $unpaid], 'principal_amount');
    }

    public function daysLate(Loan $loan): int
    {
        $dueDate = $loan->getAttribute('oldest_unpaid_due_date');

        if ($dueDate === null) {
            return 0;
        }

        $due = Carbon::parse($dueDate)->startOfDay();
        $today = now()->startOfDay();

        return $due->lt($today) ? (int) $due->diffInDays($today) : 0;
    }

    /**
     * @return array{key: string, label: string, max_days_late: int|null, provision_rate: float|int}
     */
    public function classify(int $daysLate): array
    {
        $levels = $this->levels();

        foreach ($levels as $level) {
            if ($level['max_days_late'] === null || $daysLate <= $level['max_days_late']) {
                return $level;
            }
        }

        return end($levels);
    }

    /**
     * Batas minimal hari terlambat agar masuk ke tingkat ini (atau lebih buruk).
     */
    public function minDaysLate(string $levelKey): int
    {
        $previousMax = -1;

        foreach ($this->levels() as $level) {
            if ($level['key'] === $levelKey) {
                return $previousMax + 1;
            }

            $previousMax = (int) $level['max_days_late'];
        }

        return 0;
    }

    /**
     * @return array{
     *     levels: array<string, array{label: string, loans: int, outstanding: float, provision: float}>,
     *     total_loans: int,
     *     total_outstanding: float,
     *     total_provision: float,
     *     non_performing_outstanding: float,
     *     npl_ratio: float
     * }
     */
    public function summary(int $cooperativeId): array
    {
        $levels = [];
        foreach ($this->levels() as $level) {
            $levels[$level['key']] = ['label' => $level['label'], 'loans' => 0, 'outstanding' => 0.0, 'provision' => 0.0];
        }

        $firstKey = array_key_first($levels);
        $totalLoans = 0;
        $totalOutstanding = 0.0;
        $totalProvision = 0.0;
        $nonPerforming = 0.0;

        foreach ($this->openLoansQuery($cooperativeId)->get() as $loan) {
            $level = $this->classify($this->daysLate($loan));
            $outstanding = (float) $loan->getAttribute('outstanding_principal');
            $provision = $outstanding * (float) $level['provision_rate'] / 100;

            $levels[$level['key']]['loans']++;
            $levels[$level['key']]['outstanding'] += $outstanding;
            $levels[$level['key']]['provision'] += $provision;

            $totalLoans++;
            $totalOutstanding += $outstanding;
            $totalProvision += $provision;

            if ($level['key'] !== $firstKey) {
                $nonPerforming += $outstanding;
            }
        }

        return [
            'levels' => $levels,
            'total_loans' => $totalLoans,
            'total_outstanding' => $totalOutstanding,
            'total_provision' => $totalProvision,
            'non_performing_outstanding' => $nonPerforming,
            'npl_ratio' => $totalOutstanding > 0 ? round($nonPerforming / $totalOutstanding * 100, 2) : 0.0,
        ];
    }
}
