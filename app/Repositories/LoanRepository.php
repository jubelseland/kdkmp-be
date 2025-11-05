<?php

namespace App\Repositories;

use App\Models\Loan;
use App\Repositories\Contracts\LoanRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class LoanRepository implements LoanRepositoryInterface
{
  /**
   * Get paginated loans for a member
   */
  public function getPaginatedByMember(int $memberId, array $filters = [], int $perPage = 10): LengthAwarePaginator
  {
    $query = Loan::with(['loanType', 'memberBankAccount'])
      ->where('member_id', $memberId);

    // Apply filters
    if (isset($filters['status'])) {
      $query->where('status', $filters['status']);
    }

    if (isset($filters['loan_type_id'])) {
      $query->where('loan_type_id', $filters['loan_type_id']);
    }

    if (isset($filters['from_date'])) {
      $query->where('application_date', '>=', $filters['from_date']);
    }

    if (isset($filters['to_date'])) {
      $query->where('application_date', '<=', $filters['to_date']);
    }

    return $query->orderBy('application_date', 'desc')
      ->paginate($perPage);
  }

  /**
   * Get loan by ID for a specific member
   */
  public function findByIdAndMember(int $loanId, int $memberId): ?Loan
  {
    return Loan::with(['loanType', 'memberBankAccount', 'member', 'loanSchedules', 'loanPayments'])
      ->where('id', $loanId)
      ->where('member_id', $memberId)
      ->first();
  }

  /**
   * Create a new loan
   */
  public function create(array $data): Loan
  {
    return Loan::create($data);
  }

  /**
   * Update a loan
   */
  public function update(Loan $loan, array $data): bool
  {
    return $loan->update($data);
  }

  /**
   * Cancel a loan
   */
  public function cancel(Loan $loan, ?string $reason = null): bool
  {
    return $loan->update([
      'status' => 'cancelled',
      'notes' => $reason ?? $loan->notes,
    ]);
  }

  /**
   * Get active loans for a member
   */
  public function getActiveByMember(int $memberId): Collection
  {
    return Loan::with(['loanType'])
      ->where('member_id', $memberId)
      ->whereIn('status', ['approved', 'disbursed'])
      ->orderBy('disbursement_date', 'desc')
      ->get();
  }

  /**
   * Get pending loans for a member
   */
  public function getPendingByMember(int $memberId): Collection
  {
    return Loan::with(['loanType'])
      ->where('member_id', $memberId)
      ->where('status', 'pending')
      ->orderBy('application_date', 'desc')
      ->get();
  }

  /**
   * Get loan statistics for a member
   */
  public function getMemberStatistics(int $memberId): array
  {
    $stats = Loan::where('member_id', $memberId)
      ->select(
        DB::raw('COUNT(*) as total_loans'),
        DB::raw('SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending_count'),
        DB::raw('SUM(CASE WHEN status = "approved" THEN 1 ELSE 0 END) as approved_count'),
        DB::raw('SUM(CASE WHEN status = "disbursed" THEN 1 ELSE 0 END) as active_count'),
        DB::raw('SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as completed_count'),
        DB::raw('SUM(CASE WHEN status = "rejected" THEN 1 ELSE 0 END) as rejected_count'),
        DB::raw('SUM(CASE WHEN status IN ("approved", "disbursed") THEN amount ELSE 0 END) as total_active_amount'),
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

