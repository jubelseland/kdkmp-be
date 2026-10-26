<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramPackage;
use App\Models\ProgramTransaction;
use App\Models\ProgramType;
use App\Repositories\Contracts\ProgramRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ProgramRepository implements ProgramRepositoryInterface
{
    public function paginateTypes(int $perPage = 15): LengthAwarePaginator
    {
        return ProgramType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->paginate($perPage);
    }

    public function findActiveType(int $id): ?ProgramType
    {
        return ProgramType::query()
            ->where('is_active', true)
            ->find($id);
    }

    public function paginatePackages(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ProgramPackage::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->with(['programType:id,code,name', 'partner:id,name'])
            ->orderBy('name');

        if (! empty($filters['program_type_id'])) {
            $query->where('program_type_id', $filters['program_type_id']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return $query->paginate($perPage);
    }

    public function findActivePackage(int $cooperativeId, int $id, bool $withVariants = false): ?ProgramPackage
    {
        $relations = $withVariants
            ? ['programType:id,code,name,icon', 'partner:id,name,phone,email', 'variants']
            : ['programType:id,code,name,icon', 'partner:id,name,phone,email', 'variants'];

        return ProgramPackage::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->with($relations)
            ->find($id);
    }

    public function paginateAccounts(
        int $memberId,
        int $cooperativeId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = ProgramAccount::query()
            ->with([
                'programPackage:id,program_type_id,name,partner_id',
                'programPackage.programType:id,code,name,icon',
                'programPackageVariant:id,program_package_id,name,price',
            ])
            ->where('cooperative_id', $cooperativeId)
            ->where('member_id', $memberId)
            ->whereHas('programPackage')
            ->orderByDesc('created_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['program_package_id'])) {
            $query->where('program_package_id', $filters['program_package_id']);
        }

        return $query->paginate($perPage);
    }

    public function findAccountForMember(
        int $accountId,
        int $memberId,
        int $cooperativeId,
        string $context = 'show',
    ): ?ProgramAccount {
        $query = ProgramAccount::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('member_id', $memberId);

        $query = match ($context) {
            'dashboard' => $query->with([
                'programPackage.programType',
                'programPackageVariant',
                'programObligations' => fn ($q) => $q
                    ->orderBy('period_year')
                    ->orderBy('period_month'),
                'programTransactions' => fn ($q) => $q
                    ->whereNull('deleted_at')
                    ->orderByDesc('transaction_date')
                    ->orderByDesc('id')
                    ->limit(7),
            ]),
            'summary' => $query->with([
                'programPackage:id,name,program_type_id',
                'programPackage.programType:id,code,name',
            ]),
            'basic' => $query,
            default => $query->with([
                'programPackage.programType',
                'programPackage.partner',
                'programPackageVariant',
                'programObligations' => fn ($q) => $q
                    ->orderBy('period_year')
                    ->orderBy('period_month'),
                'programTransactions' => fn ($q) => $q
                    ->whereNull('deleted_at')
                    ->orderByDesc('transaction_date')
                    ->orderByDesc('id')
                    ->limit(5),
            ]),
        };

        return $query->find($accountId);
    }

    public function paginateAccountTransactions(
        int $accountId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = ProgramTransaction::query()
            ->where('program_account_id', $accountId)
            ->visibleToMember($filters['confirmation_status'] ?? null)
            ->with(['paymentMethod:id,name', 'programObligation:id,installment_number,period_year,period_month'])
            ->orderByDesc('transaction_date')
            ->orderByDesc('created_at');

        if (! empty($filters['transaction_type'])) {
            $query->where('transaction_type', $filters['transaction_type']);
        }

        if (! empty($filters['confirmation_status'])) {
            $query->where('confirmation_status', $filters['confirmation_status']);
        }

        if (! empty($filters['start_date'])) {
            $query->where('transaction_date', '>=', $filters['start_date']);
        }

        if (! empty($filters['end_date'])) {
            $query->where('transaction_date', '<=', $filters['end_date']);
        }

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($builder) use ($search) {
                $builder->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return $query->paginate($perPage);
    }

    public function transactionSummary(int $accountId): array
    {
        $aggregates = ProgramTransaction::query()
            ->where('program_account_id', $accountId)
            ->where('confirmation_status', 'confirmed')
            ->selectRaw("
                COALESCE(SUM(CASE WHEN transaction_type = 'deposit' THEN amount ELSE 0 END), 0) as total_deposits,
                COALESCE(SUM(CASE WHEN transaction_type = 'withdrawal' THEN amount ELSE 0 END), 0) as total_withdrawals,
                COALESCE(SUM(CASE WHEN transaction_type = 'booking' THEN amount ELSE 0 END), 0) as total_booking,
                COALESCE(SUM(CASE WHEN transaction_type = 'refund' THEN amount ELSE 0 END), 0) as total_refund
            ")
            ->first();

        return [
            'total_deposits' => (float) ($aggregates->total_deposits ?? 0),
            'total_withdrawals' => (float) ($aggregates->total_withdrawals ?? 0),
            'total_booking' => (float) ($aggregates->total_booking ?? 0),
            'total_refund' => (float) ($aggregates->total_refund ?? 0),
            'pending_count' => ProgramTransaction::query()
                ->where('program_account_id', $accountId)
                ->where('confirmation_status', 'pending')
                ->count(),
        ];
    }

    public function findAccountTransaction(int $accountId, int $transactionId): ?ProgramTransaction
    {
        return ProgramTransaction::query()
            ->where('program_account_id', $accountId)
            ->with(['paymentMethod', 'programObligation', 'processedBy:id,name'])
            ->find($transactionId);
    }

    public function paginateAccountObligations(
        int $accountId,
        array $filters = [],
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = ProgramObligation::query()
            ->where('program_account_id', $accountId)
            ->orderBy('period_year')
            ->orderBy('period_month');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['period_year'])) {
            $query->where('period_year', $filters['period_year']);
        }

        if (! empty($filters['period_month'])) {
            $query->where('period_month', $filters['period_month']);
        }

        return $query->paginate($perPage);
    }

    public function obligationSummary(int $accountId): array
    {
        $aggregates = ProgramObligation::query()
            ->where('program_account_id', $accountId)
            ->selectRaw("
                COUNT(*) as total,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END), 0) as paid,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END), 0) as pending,
                COALESCE(SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END), 0) as overdue,
                COALESCE(SUM(obligated_amount), 0) as total_obligated,
                COALESCE(SUM(paid_amount), 0) as total_paid,
                COALESCE(SUM(remaining_amount), 0) as total_remaining
            ")
            ->first();

        return [
            'total' => (int) ($aggregates->total ?? 0),
            'paid' => (int) ($aggregates->paid ?? 0),
            'pending' => (int) ($aggregates->pending ?? 0),
            'overdue' => (int) ($aggregates->overdue ?? 0),
            'total_obligated' => (float) ($aggregates->total_obligated ?? 0),
            'total_paid' => (float) ($aggregates->total_paid ?? 0),
            'total_remaining' => (float) ($aggregates->total_remaining ?? 0),
        ];
    }

    public function findAccountObligation(int $accountId, int $obligationId): ?ProgramObligation
    {
        return ProgramObligation::query()
            ->where('program_account_id', $accountId)
            ->with(['programTransactions' => function ($query) {
                $query->where('confirmation_status', 'confirmed')
                    ->orderByDesc('transaction_date');
            }])
            ->find($obligationId);
    }

    public function findAccountObligationForUpdate(int $accountId, int $obligationId): ?ProgramObligation
    {
        return ProgramObligation::query()
            ->whereKey($obligationId)
            ->where('program_account_id', $accountId)
            ->lockForUpdate()
            ->first();
    }

    public function lockAccountById(int $accountId): ProgramAccount
    {
        return ProgramAccount::query()
            ->whereKey($accountId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function sumCoveredObligationAmount(int $obligationId): float
    {
        return (float) ProgramTransaction::query()
            ->where('program_obligation_id', $obligationId)
            ->whereIn('confirmation_status', ['pending', 'confirmed'])
            ->sum('amount');
    }

    public function createTransaction(array $data): ProgramTransaction
    {
        return ProgramTransaction::query()->create($data);
    }

    public function findCurrentObligation(int $accountId, int $year, int $month): ?ProgramObligation
    {
        return ProgramObligation::query()
            ->where('program_account_id', $accountId)
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->where('status', '!=', 'paid')
            ->first();
    }

    public function findNextOpenObligation(int $accountId): ?ProgramObligation
    {
        return ProgramObligation::query()
            ->where('program_account_id', $accountId)
            ->whereIn('status', ['pending', 'overdue'])
            ->orderBy('period_year')
            ->orderBy('period_month')
            ->first();
    }
}
