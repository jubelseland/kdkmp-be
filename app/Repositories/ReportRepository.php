<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Member;
use App\Models\SavingAccount;
use App\Repositories\Contracts\ReportRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReportRepository implements ReportRepositoryInterface
{
    public function activeMemberSummary(int $cooperativeId): array
    {
        $summary = Member::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('membership_status', 'active')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN gender = 'male' THEN 1 ELSE 0 END) as male")
            ->selectRaw("SUM(CASE WHEN gender = 'female' THEN 1 ELSE 0 END) as female")
            ->first();

        return [
            'total' => (int) ($summary?->total ?? 0),
            'male' => (int) ($summary?->male ?? 0),
            'female' => (int) ($summary?->female ?? 0),
        ];
    }

    public function savingsSummary(int $cooperativeId): array
    {
        $total = (float) SavingAccount::query()
            ->where('cooperative_id', $cooperativeId)
            ->sum('balance');

        $byType = SavingAccount::query()
            ->join('saving_types', 'saving_accounts.saving_type_id', '=', 'saving_types.id')
            ->where('saving_accounts.cooperative_id', $cooperativeId)
            ->selectRaw('saving_types.id, saving_types.code, saving_types.name, SUM(saving_accounts.balance) as total_balance')
            ->groupBy('saving_types.id', 'saving_types.code', 'saving_types.name')
            ->orderBy('saving_types.name')
            ->get()
            ->map(fn (object $item): array => [
                'id' => (int) $item->id,
                'code' => (string) $item->code,
                'name' => (string) $item->name,
                'total_balance' => (float) $item->total_balance,
            ])
            ->all();

        return [
            'total' => $total,
            'by_type' => $byType,
        ];
    }

    public function paginateMemberTransactions(
        int $memberId,
        int $cooperativeId,
        array $filters,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $queries = [];
        $type = $filters['type'] ?? null;

        if ($type === null || $type === 'savings') {
            $queries[] = $this->savingTransactionsQuery($memberId, $cooperativeId, $filters);
        }

        if ($type === null || $type === 'loans') {
            $queries[] = $this->loanPaymentsQuery($memberId, $cooperativeId, $filters);
            $queries[] = $this->loanDisbursementsQuery($memberId, $cooperativeId, $filters);
        }

        if ($type === null || $type === 'programs') {
            $queries[] = $this->programTransactionsQuery($memberId, $cooperativeId, $filters);
        }

        if ($type === null || $type === 'shu') {
            $queries[] = $this->shuDistributionsQuery($memberId, $cooperativeId, $filters);
        }

        if ($type === null || $type === 'orders') {
            $queries[] = $this->ordersQuery($memberId, $cooperativeId, $filters);
        }

        if ($type === null || $type === 'withdrawals') {
            $queries[] = $this->withdrawalsQuery($memberId, $cooperativeId, $filters);
        }

        /** @var Builder $union */
        $union = array_shift($queries);
        foreach ($queries as $query) {
            $union->unionAll($query);
        }

        return DB::query()
            ->fromSub($union, 'report_transactions')
            ->orderByDesc('transaction_date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    private function savingTransactionsQuery(int $memberId, int $cooperativeId, array $filters): Builder
    {
        $query = DB::table('saving_transactions')
            ->join('saving_accounts', 'saving_transactions.saving_account_id', '=', 'saving_accounts.id')
            ->join('saving_types', 'saving_accounts.saving_type_id', '=', 'saving_types.id')
            ->where('saving_accounts.member_id', $memberId)
            ->where('saving_transactions.cooperative_id', $cooperativeId)
            ->whereNull('saving_transactions.deleted_at')
            ->select([
                'saving_transactions.id',
                DB::raw("'savings' as type"),
                'saving_transactions.reference_number',
                'saving_transactions.amount',
                'saving_transactions.description',
                'saving_types.name as subject_name',
                'saving_transactions.confirmation_status as status',
                'saving_transactions.transaction_date',
                'saving_transactions.created_at',
                DB::raw('NULL as sub_type'),
            ]);

        return $this->applyFilters(
            $query,
            $filters,
            'saving_transactions.confirmation_status',
            'saving_transactions.transaction_date',
        );
    }

    private function loanPaymentsQuery(int $memberId, int $cooperativeId, array $filters): Builder
    {
        $query = DB::table('loan_payments')
            ->join('loans', 'loan_payments.loan_id', '=', 'loans.id')
            ->join('loan_types', 'loans.loan_type_id', '=', 'loan_types.id')
            ->where('loans.member_id', $memberId)
            ->where('loan_payments.cooperative_id', $cooperativeId)
            ->whereNull('loan_payments.deleted_at')
            ->whereNull('loans.deleted_at')
            ->select([
                'loan_payments.id',
                DB::raw("'loan_payment' as type"),
                'loan_payments.reference_number',
                'loan_payments.amount',
                DB::raw('NULL as description'),
                'loan_types.name as subject_name',
                'loan_payments.status',
                'loan_payments.payment_date as transaction_date',
                'loan_payments.created_at',
                DB::raw('NULL as sub_type'),
            ]);

        return $this->applyFilters($query, $filters, 'loan_payments.status', 'loan_payments.payment_date');
    }

    private function loanDisbursementsQuery(int $memberId, int $cooperativeId, array $filters): Builder
    {
        $query = DB::table('loans')
            ->join('loan_types', 'loans.loan_type_id', '=', 'loan_types.id')
            ->where('loans.member_id', $memberId)
            ->where('loans.cooperative_id', $cooperativeId)
            ->whereNull('loans.deleted_at')
            ->whereNotNull('loans.disbursement_date')
            ->whereIn('loans.status', ['active', 'completed', 'defaulted'])
            ->select([
                'loans.id',
                DB::raw("'loan_disbursement' as type"),
                'loans.loan_number as reference_number',
                'loans.amount',
                DB::raw('NULL as description'),
                'loan_types.name as subject_name',
                'loans.status',
                'loans.disbursement_date as transaction_date',
                'loans.created_at',
                DB::raw('NULL as sub_type'),
            ]);

        return $this->applyFilters($query, $filters, 'loans.status', 'loans.disbursement_date');
    }

    private function programTransactionsQuery(int $memberId, int $cooperativeId, array $filters): Builder
    {
        $query = DB::table('program_transactions')
            ->join('program_accounts', 'program_transactions.program_account_id', '=', 'program_accounts.id')
            ->join('program_packages', 'program_accounts.program_package_id', '=', 'program_packages.id')
            ->where('program_accounts.member_id', $memberId)
            ->where('program_transactions.cooperative_id', $cooperativeId)
            ->whereNull('program_transactions.deleted_at')
            ->select([
                'program_transactions.id',
                DB::raw("'program' as type"),
                'program_transactions.reference_number',
                'program_transactions.amount',
                'program_transactions.description',
                'program_packages.name as subject_name',
                'program_transactions.confirmation_status as status',
                'program_transactions.transaction_date',
                'program_transactions.created_at',
                'program_transactions.transaction_type as sub_type',
            ]);

        return $this->applyFilters(
            $query,
            $filters,
            'program_transactions.confirmation_status',
            'program_transactions.transaction_date',
        );
    }

    private function shuDistributionsQuery(int $memberId, int $cooperativeId, array $filters): Builder
    {
        $query = DB::table('shu_distributions')
            ->join('shu_periods', 'shu_distributions.shu_period_id', '=', 'shu_periods.id')
            ->where('shu_distributions.member_id', $memberId)
            ->where('shu_distributions.cooperative_id', $cooperativeId)
            ->whereNull('shu_distributions.deleted_at')
            ->where('shu_distributions.status', 'paid')
            ->whereNotNull('shu_distributions.paid_at')
            ->select([
                'shu_distributions.id',
                DB::raw("'shu' as type"),
                DB::raw('NULL as reference_number'),
                'shu_distributions.total_amount as amount',
                'shu_distributions.notes as description',
                DB::raw('CAST(shu_periods.period_year AS CHAR) as subject_name'),
                'shu_distributions.status',
                DB::raw('DATE(shu_distributions.paid_at) as transaction_date'),
                'shu_distributions.created_at',
                DB::raw('NULL as sub_type'),
            ]);

        return $this->applyFilters($query, $filters, 'shu_distributions.status', 'shu_distributions.paid_at');
    }

    private function ordersQuery(int $memberId, int $cooperativeId, array $filters): Builder
    {
        $query = DB::table('orders')
            ->where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId)
            ->whereNull('deleted_at')
            ->select([
                'id',
                DB::raw("'order' as type"),
                'order_number as reference_number',
                'total_amount as amount',
                DB::raw('NULL as description'),
                DB::raw('NULL as subject_name'),
                'status',
                'order_date as transaction_date',
                'created_at',
                DB::raw('NULL as sub_type'),
            ]);

        return $this->applyFilters($query, $filters, 'status', 'order_date');
    }

    private function withdrawalsQuery(int $memberId, int $cooperativeId, array $filters): Builder
    {
        $query = DB::table('saving_withdrawals')
            ->join('saving_accounts', 'saving_withdrawals.saving_account_id', '=', 'saving_accounts.id')
            ->join('saving_types', 'saving_accounts.saving_type_id', '=', 'saving_types.id')
            ->where('saving_withdrawals.member_id', $memberId)
            ->where('saving_withdrawals.cooperative_id', $cooperativeId)
            ->whereNull('saving_withdrawals.deleted_at')
            ->select([
                'saving_withdrawals.id',
                DB::raw("'withdrawal' as type"),
                'saving_withdrawals.bank_reference_number as reference_number',
                'saving_withdrawals.amount',
                DB::raw('NULL as description'),
                'saving_types.name as subject_name',
                'saving_withdrawals.status',
                'saving_withdrawals.request_date as transaction_date',
                'saving_withdrawals.created_at',
                DB::raw('NULL as sub_type'),
            ]);

        return $this->applyFilters(
            $query,
            $filters,
            'saving_withdrawals.status',
            'saving_withdrawals.request_date',
        );
    }

    private function applyFilters(
        Builder $query,
        array $filters,
        string $statusColumn,
        string $dateColumn,
    ): Builder {
        if (! empty($filters['status'])) {
            $query->where($statusColumn, $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDateFrom($dateColumn, $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDateUntil($dateColumn, $filters['date_to']);
        }

        return $query;
    }
}
