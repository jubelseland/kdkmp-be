<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanSchedule;
use App\Models\LoanType;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface LoanRepositoryInterface
{
    public function getPaginatedByMember(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findByIdAndMember(int $loanId, int $memberId, ?int $cooperativeId = null): ?Loan;

    public function findOwnedLoan(int $loanId, int $memberId, int $cooperativeId, bool $withRelations = true): ?Loan;

    public function create(array $data): Loan;

    public function update(Loan $loan, array $data): bool;

    public function cancel(Loan $loan, ?string $reason = null): bool;

    /**
     * @param  array{status?: string|null}  $filters
     */
    public function paginateTypes(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findType(int $cooperativeId, int $id): ?LoanType;

    public function findActiveType(int $cooperativeId, int $id): ?LoanType;

    public function paginateSchedules(int $loanId, int $perPage = 15): LengthAwarePaginator;

    public function findSchedule(int $loanId, int $scheduleId): ?LoanSchedule;

    /**
     * @return Collection<int, LoanPayment>
     */
    public function getSchedulePayments(int $scheduleId): Collection;

    public function paginatePayments(int $loanId, int $perPage = 15): LengthAwarePaginator;

    public function findPayment(int $loanId, int $paymentId): ?LoanPayment;

    public function getActiveByMember(int $memberId): Collection;

    public function getPendingByMember(int $memberId): Collection;

    public function findPendingByMember(int $loanId, int $memberId): ?Loan;

    public function hasInFlightApplication(int $memberId): bool;

    public function getMemberStatistics(int $memberId): array;
}
