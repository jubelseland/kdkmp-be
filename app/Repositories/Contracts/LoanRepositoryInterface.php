<?php

namespace App\Repositories\Contracts;

use App\Models\Loan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface LoanRepositoryInterface
{
  /**
   * Get paginated loans for a member
   *
   * @param int $memberId
   * @param array $filters
   * @param int $perPage
   * @return LengthAwarePaginator
   */
  public function getPaginatedByMember(int $memberId, array $filters = [], int $perPage = 10): LengthAwarePaginator;

  /**
   * Get loan by ID for a specific member
   *
   * @param int $loanId
   * @param int $memberId
   * @return Loan|null
   */
  public function findByIdAndMember(int $loanId, int $memberId): ?Loan;

  /**
   * Create a new loan
   *
   * @param array $data
   * @return Loan
   */
  public function create(array $data): Loan;

  /**
   * Update a loan
   *
   * @param Loan $loan
   * @param array $data
   * @return bool
   */
  public function update(Loan $loan, array $data): bool;

  /**
   * Cancel a loan
   *
   * @param Loan $loan
   * @param string|null $reason
   * @return bool
   */
  public function cancel(Loan $loan, ?string $reason = null): bool;

  /**
   * Get active loans for a member
   *
   * @param int $memberId
   * @return Collection
   */
  public function getActiveByMember(int $memberId): Collection;

  /**
   * Get pending loans for a member
   *
   * @param int $memberId
   * @return Collection
   */
  public function getPendingByMember(int $memberId): Collection;

  /**
   * Get loan statistics for a member
   *
   * @param int $memberId
   * @return array
   */
  public function getMemberStatistics(int $memberId): array;
}

