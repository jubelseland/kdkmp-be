<?php

namespace App\Repositories\Contracts;

use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface SavingRepositoryInterface
{
  /**
   * Get all saving accounts for a member
   *
   * @param int $memberId
   * @param int $cooperativeId
   * @return Collection
   */
  public function getAccountsByMember(int $memberId, int $cooperativeId): Collection;

  /**
   * Get saving account by ID for a specific member
   *
   * @param int $accountId
   * @param int $memberId
   * @param int $cooperativeId
   * @return SavingAccount|null
   */
  public function findAccountByIdAndMember(int $accountId, int $memberId, int $cooperativeId): ?SavingAccount;

  /**
   * Get total balance for a member
   *
   * @param int $memberId
   * @param int $cooperativeId
   * @return float
   */
  public function getTotalBalance(int $memberId, int $cooperativeId): float;

  /**
   * Create a deposit transaction
   *
   * @param array $data
   * @return SavingTransaction
   */
  public function createDeposit(array $data): SavingTransaction;

  /**
   * Get paginated transactions for a member
   *
   * @param int $memberId
   * @param array $filters
   * @param int $perPage
   * @return LengthAwarePaginator
   */
  public function getPaginatedTransactions(int $memberId, array $filters = [], int $perPage = 10): LengthAwarePaginator;

  /**
   * Get transaction by ID for a specific member
   *
   * @param int $transactionId
   * @param int $memberId
   * @return SavingTransaction|null
   */
  public function findTransactionByIdAndMember(int $transactionId, int $memberId): ?SavingTransaction;

  /**
   * Get balance by saving type for a member
   *
   * @param int $memberId
   * @param int $cooperativeId
   * @return array
   */
  public function getBalanceByType(int $memberId, int $cooperativeId): array;

  /**
   * Get saving account statistics for a member
   *
   * @param int $memberId
   * @param int $cooperativeId
   * @return array
   */
  public function getMemberStatistics(int $memberId, int $cooperativeId): array;
}

