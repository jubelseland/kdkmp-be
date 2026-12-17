<?php

namespace App\Services;

use App\Enums\ShuCapitalBalanceMethod;
use App\Models\SavingAccount;
use App\Models\ShuPeriod;
use App\Support\SavingBalanceHistory;
use Carbon\CarbonImmutable;

/**
 * Dasar Jasa Modal SHU: saldo simpanan anggota pada masa periode.
 */
class ShuCapitalBalanceService
{
    /**
     * @return array<int, float> dasar Jasa Modal per member_id, hanya yang lebih dari nol
     */
    public function basisByMember(ShuPeriod $period, ShuCapitalBalanceMethod $method): array
    {
        $dates = $this->measuredDates($period, $method);

        // Jenis simpanan yang dihitung diatur per koperasi lewat counts_for_shu_capital.
        $accounts = SavingAccount::query()
            ->where('cooperative_id', $period->cooperative_id)
            ->whereDoesntHave('savingType', fn ($type) => $type->withTrashed()->where('counts_for_shu_capital', false))
            ->get(['id', 'member_id', 'balance']);

        $laterTransactions = SavingBalanceHistory::transactionsAfter($period->cooperative_id, $dates[0]);

        $basis = [];

        foreach ($accounts as $account) {
            $later = $laterTransactions->get($account->id, collect());
            $total = 0.0;

            foreach ($dates as $date) {
                $total += SavingBalanceHistory::balanceAt((float) $account->balance, $later, $date);
            }

            $average = $total / count($dates);

            if ($average > 0) {
                $basis[$account->member_id] = ($basis[$account->member_id] ?? 0) + $average;
            }
        }

        return $basis;
    }

    /**
     * Tanggal saldo diukur, urut dari yang paling awal.
     *
     * @return non-empty-list<string>
     */
    private function measuredDates(ShuPeriod $period, ShuCapitalBalanceMethod $method): array
    {
        $end = CarbonImmutable::parse($period->period_end_date);
        $dates = [];

        if ($method === ShuCapitalBalanceMethod::MonthlyAverage) {
            $monthEnd = CarbonImmutable::parse($period->period_start_date)->endOfMonth();

            while ($monthEnd->toDateString() < $end->toDateString()) {
                $dates[] = $monthEnd->toDateString();
                $monthEnd = $monthEnd->addMonthNoOverflow()->endOfMonth();
            }
        }

        $dates[] = $end->toDateString();

        return $dates;
    }
}
