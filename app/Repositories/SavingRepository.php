<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Repositories\Contracts\SavingRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class SavingRepository implements SavingRepositoryInterface
{
    public function getAccountsByMember(int $memberId, int $cooperativeId): Collection
    {
        return SavingAccount::with(['savingType', 'cooperative'])
            ->withSum(['savingWithdrawals as reserved_amount' => fn ($query) => $query->whereIn('status', ['requested', 'approved'])], 'amount')
            ->where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId)
            ->get();
    }

    public function findAccountByIdAndMember(int $accountId, int $memberId, int $cooperativeId): ?SavingAccount
    {
        return SavingAccount::with(['savingType', 'cooperative', 'savingTransactions' => function ($query) {
            $query->orderBy('created_at', 'desc')->limit(10);
        }])
            ->withSum(['savingWithdrawals as reserved_amount' => fn ($query) => $query->whereIn('status', ['requested', 'approved'])], 'amount')
            ->where('id', $accountId)
            ->where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId)
            ->first();
    }

    public function getTotalBalance(int $memberId, int $cooperativeId): float
    {
        return (float) SavingAccount::where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId)
            ->sum('balance');
    }

    public function createDeposit(array $data): SavingTransaction
    {
        return SavingTransaction::create($data);
    }

    public function getPaginatedTransactions(
        int $memberId,
        int $cooperativeId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator {
        $savingAccountIds = SavingAccount::query()
            ->where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId)
            ->pluck('id');

        $query = SavingTransaction::with(['savingAccount.savingType', 'paymentMethod'])
            ->whereIn('saving_account_id', $savingAccountIds)
            ->where('cooperative_id', $cooperativeId)
            ->visibleToMember($filters['confirmation_status'] ?? null);

        if (! empty($filters['saving_account_id'])) {
            $query->where('saving_account_id', $filters['saving_account_id']);
        }

        if (! empty($filters['transaction_type'])) {
            $query->where('transaction_type', $filters['transaction_type']);
        }

        if (! empty($filters['flow'])) {
            $flow = strtolower((string) $filters['flow']);
            if ($flow === 'withdrawal') {
                $query->where('transaction_type', 'penarikan');
            } elseif ($flow === 'deposit') {
                $query->where('transaction_type', '!=', 'penarikan');
            }
        }

        if (! empty($filters['confirmation_status'])) {
            $query->where('confirmation_status', $filters['confirmation_status']);
        }

        if (! empty($filters['date_from'])) {
            $query->where('transaction_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->where('transaction_date', '<=', $filters['date_to']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search) {
                $builder->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('transaction_type', 'like', "%{$search}%")
                    ->orWhereHas('savingAccount', function ($accountQuery) use ($search) {
                        $accountQuery->where('account_number', 'like', "%{$search}%")
                            ->orWhereHas('savingType', function ($typeQuery) use ($search) {
                                $typeQuery->where('name', 'like', "%{$search}%")
                                    ->orWhere('code', 'like', "%{$search}%");
                            });
                    })
                    ->orWhereHas('paymentMethod', function ($paymentQuery) use ($search) {
                        $paymentQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    public function findTransactionByIdAndMember(
        int $transactionId,
        int $memberId,
        int $cooperativeId,
    ): ?SavingTransaction {
        return SavingTransaction::with([
            'savingAccount.savingType',
            'paymentMethod',
            'savingAccount.member',
        ])
            ->where('id', $transactionId)
            ->where('cooperative_id', $cooperativeId)
            ->whereHas('savingAccount', function ($q) use ($memberId) {
                $q->where('member_id', $memberId);
            })
            ->first();
    }

    public function getPaginatedObligations(
        int $memberId,
        int $cooperativeId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator {
        return $this->obligationQuery($memberId, $cooperativeId, $filters)
            ->with(['savingType'])
            ->orderBy('period_year', 'desc')
            ->orderBy('period_month', 'desc')
            ->paginate($perPage);
    }

    /**
     * Total dari seluruh tagihan yang lolos filter, bukan hanya satu halaman.
     *
     * @param  array<string, mixed>  $filters
     * @return array{total_obligated_amount: float, total_paid_amount: float, total_remaining_amount: float}
     */
    public function summarizeObligations(int $memberId, int $cooperativeId, array $filters = []): array
    {
        $query = $this->obligationQuery($memberId, $cooperativeId, $filters);

        return [
            'total_obligated_amount' => (float) (clone $query)->sum('obligated_amount'),
            'total_paid_amount' => (float) (clone $query)->sum('paid_amount'),
            'total_remaining_amount' => (float) (clone $query)->sum('remaining_amount'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function obligationQuery(int $memberId, int $cooperativeId, array $filters): Builder
    {
        $query = SavingObligation::query()
            ->where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId)
            ->where('is_release', true);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['period_year'])) {
            $query->where('period_year', $filters['period_year']);
        }

        if (! empty($filters['period_month'])) {
            $query->where('period_month', $filters['period_month']);
        }

        if (! empty($filters['saving_type_id'])) {
            $query->where('saving_type_id', $filters['saving_type_id']);
        }

        return $query;
    }

    public function findObligationByIdAndMember(
        int $obligationId,
        int $memberId,
        int $cooperativeId,
    ): ?SavingObligation {
        return SavingObligation::query()
            ->with(['savingType', 'member'])
            ->where('id', $obligationId)
            ->where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId)
            ->where('is_release', true)
            ->first();
    }

    public function getObligationTransactions(int $obligationId): Collection
    {
        return SavingTransaction::with(['paymentMethod'])
            ->where('saving_obligation_id', $obligationId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function getPaginatedTypes(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = SavingType::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true);

        if (array_key_exists('is_mandatory', $filters) && $filters['is_mandatory'] !== null) {
            $query->where('is_mandatory', $filters['is_mandatory']);
        }

        if (array_key_exists('is_withdrawable', $filters) && $filters['is_withdrawable'] !== null) {
            $query->where('is_withdrawable', $filters['is_withdrawable']);
        }

        return $query->orderBy('is_mandatory', 'desc')
            ->orderBy('name', 'asc')
            ->paginate($perPage);
    }

    public function getPaginatedWithdrawals(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = SavingWithdrawal::query()
            ->with([
                'savingAccount.savingType',
                'memberBankAccount',
            ])
            ->where('member_id', $memberId)
            ->orderBy('created_at', 'desc');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->paginate($perPage);
    }

    public function findWithdrawalByIdAndMember(int $withdrawalId, int $memberId): ?SavingWithdrawal
    {
        return SavingWithdrawal::query()
            ->with([
                'savingAccount.savingType',
                'memberBankAccount',
                'approvedBy',
                'disbursedBy',
            ])
            ->where('member_id', $memberId)
            ->find($withdrawalId);
    }

    public function createWithdrawal(array $data): SavingWithdrawal
    {
        return SavingWithdrawal::query()->create($data);
    }

    /**
     * @return list<array{saving_type_id: int, saving_type_name: string, total_balance: float, account_count: int}>
     */
    public function getBalanceByType(int $memberId, int $cooperativeId): array
    {
        return SavingAccount::with('savingType')
            ->withSum(['savingWithdrawals as reserved_amount' => fn ($query) => $query->whereIn('status', ['requested', 'approved'])], 'amount')
            ->where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId)
            ->get()
            ->groupBy('saving_type_id')
            ->map(function ($accounts) {
                $firstAccount = $accounts->first();

                return [
                    'saving_type_id' => $firstAccount->saving_type_id,
                    'saving_type_name' => $firstAccount->savingType->name,
                    'total_balance' => (float) $accounts->sum('balance'),
                    'available_balance' => (float) $accounts->sum('available_balance'),
                    'account_count' => $accounts->count(),
                ];
            })
            ->values()
            ->toArray();
    }

    /**
     * @return array{total_accounts: int, total_balance: float, total_deposits: float, total_withdrawals: float}
     */
    public function getMemberStatistics(int $memberId, int $cooperativeId): array
    {
        $accounts = SavingAccount::where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId)
            ->get();

        return [
            'total_accounts' => $accounts->count(),
            'total_balance' => (float) $accounts->sum('balance'),
            'total_deposits' => (float) $accounts->sum('total_deposits'),
            'total_withdrawals' => (float) $accounts->sum('total_withdrawals'),
        ];
    }
}
