<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\LoanType;
use App\Repositories\Contracts\LoanRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class LoanRepository implements LoanRepositoryInterface
{
    public function getPaginatedByMember(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Loan::with(['loanType', 'memberBankAccount'])
            ->where('member_id', $memberId);

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['loan_type_id'])) {
            $query->where('loan_type_id', $filters['loan_type_id']);
        }

        if (! empty($filters['from_date'])) {
            $query->where('application_date', '>=', $filters['from_date']);
        }

        if (! empty($filters['to_date'])) {
            $query->where('application_date', '<=', $filters['to_date']);
        }

        return $query->orderBy('application_date', 'desc')->paginate($perPage);
    }

    public function findByIdAndMember(int $loanId, int $memberId, ?int $cooperativeId = null): ?Loan
    {
        $query = Loan::with(['loanType', 'memberBankAccount', 'member', 'loanSchedules'])
            ->where('id', $loanId)
            ->where('member_id', $memberId);

        if ($cooperativeId !== null) {
            $query->where('cooperative_id', $cooperativeId);
        }

        return $query->first();
    }

    public function findOwnedLoan(int $loanId, int $memberId, int $cooperativeId, bool $withRelations = true): ?Loan
    {
        $query = Loan::query()
            ->where('id', $loanId)
            ->where('member_id', $memberId)
            ->where('cooperative_id', $cooperativeId);

        if ($withRelations) {
            $query->with(['member.user', 'loanType']);
        }

        return $query->first();
    }

    public function create(array $data): Loan
    {
        return Loan::create($data);
    }

    public function update(Loan $loan, array $data): bool
    {
        return $loan->update($data);
    }

    public function cancel(Loan $loan, ?string $reason = null): bool
    {
        return $loan->update([
            'status' => 'cancelled',
            'notes' => $reason ?? $loan->notes,
        ]);
    }

    public function paginateTypes(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = LoanType::query()
            ->where('cooperative_id', $cooperativeId)
            ->orderBy('name');

        $status = $filters['status'] ?? null;
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->paginate($perPage);
    }

    public function findType(int $cooperativeId, int $id): ?LoanType
    {
        return LoanType::query()
            ->where('cooperative_id', $cooperativeId)
            ->find($id);
    }

    public function findActiveType(int $cooperativeId, int $id): ?LoanType
    {
        return LoanType::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->find($id);
    }

    public function paginateSchedules(int $loanId, int $perPage = 15): LengthAwarePaginator
    {
        return LoanSchedule::query()
            ->where('loan_id', $loanId)
            ->orderBy('installment_number', 'asc')
            ->paginate($perPage);
    }

    public function findSchedule(int $loanId, int $scheduleId): ?LoanSchedule
    {
        return LoanSchedule::query()
            ->where('loan_id', $loanId)
            ->where('id', $scheduleId)
            ->first();
    }

    public function getSchedulePayments(int $scheduleId): Collection
    {
        return LoanPayment::query()
            ->with(['paymentMethod', 'processedBy'])
            ->where('loan_schedule_id', $scheduleId)
            ->orderByDesc('created_at')
            ->get();
    }

    public function paginatePayments(int $loanId, int $perPage = 15): LengthAwarePaginator
    {
        return LoanPayment::query()
            ->with(['paymentMethod', 'loanSchedule', 'processedBy'])
            ->where('loan_id', $loanId)
            ->visibleToMember()
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    public function findPayment(int $loanId, int $paymentId): ?LoanPayment
    {
        return LoanPayment::query()
            ->with(['paymentMethod', 'loanSchedule', 'processedBy'])
            ->where('loan_id', $loanId)
            ->where('id', $paymentId)
            ->first();
    }

    public function getActiveByMember(int $memberId): Collection
    {
        return Loan::with(['loanType'])
            ->where('member_id', $memberId)
            ->whereIn('status', ['approved', 'active'])
            ->orderByDesc('disbursement_date')
            ->get();
    }

    public function getPendingByMember(int $memberId): Collection
    {
        return Loan::with(['loanType'])
            ->where('member_id', $memberId)
            ->where('status', 'pending')
            ->orderByDesc('application_date')
            ->get();
    }

    public function findPendingByMember(int $loanId, int $memberId): ?Loan
    {
        return Loan::query()
            ->with(['loanType', 'memberBankAccount'])
            ->where('id', $loanId)
            ->where('member_id', $memberId)
            ->where('status', 'pending')
            ->first();
    }

    public function hasInFlightApplication(int $memberId): bool
    {
        return Loan::query()
            ->where('member_id', $memberId)
            ->whereIn('status', ['pending', 'approved'])
            ->exists();
    }

    public function getMemberStatistics(int $memberId): array
    {
        $stats = Loan::where('member_id', $memberId)
            ->select(
                DB::raw('COUNT(*) as total_loans'),
                DB::raw('SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending_count'),
                DB::raw('SUM(CASE WHEN status = "approved" THEN 1 ELSE 0 END) as approved_count'),
                DB::raw('SUM(CASE WHEN status = "active" THEN 1 ELSE 0 END) as active_count'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as completed_count'),
                DB::raw('SUM(CASE WHEN status = "rejected" THEN 1 ELSE 0 END) as rejected_count'),
                DB::raw('SUM(CASE WHEN status IN ("approved", "active") THEN amount ELSE 0 END) as total_active_amount'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN amount ELSE 0 END) as total_completed_amount')
            )
            ->first();

        return [
            'total_loans' => (int) $stats->total_loans,
            'pending_count' => (int) $stats->pending_count,
            'approved_count' => (int) $stats->approved_count,
            'active_count' => (int) $stats->active_count,
            'completed_count' => (int) $stats->completed_count,
            'rejected_count' => (int) $stats->rejected_count,
            'total_active_amount' => (float) $stats->total_active_amount,
            'total_completed_amount' => (float) $stats->total_completed_amount,
        ];
    }
}
