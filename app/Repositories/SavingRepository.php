<?php

namespace App\Repositories;

use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Repositories\Contracts\SavingRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SavingRepository implements SavingRepositoryInterface
{
  /**
   * Get all saving accounts for a member
   */
  public function getAccountsByMember(int $memberId, int $cooperativeId): Collection
  {
    return SavingAccount::with(['savingType', 'cooperative'])
      ->where('member_id', $memberId)
      ->where('cooperative_id', $cooperativeId)
      ->get();
  }

  /**
   * Get saving account by ID for a specific member
   */
  public function findAccountByIdAndMember(int $accountId, int $memberId, int $cooperativeId): ?SavingAccount
  {
    return SavingAccount::with(['savingType', 'cooperative', 'savingTransactions' => function ($query) {
      $query->orderBy('created_at', 'desc')->limit(10);
    }])
      ->where('id', $accountId)
      ->where('member_id', $memberId)
      ->where('cooperative_id', $cooperativeId)
      ->first();
  }

  /**
   * Get total balance for a member
   */
  public function getTotalBalance(int $memberId, int $cooperativeId): float
  {
    return (float) SavingAccount::where('member_id', $memberId)
      ->where('cooperative_id', $cooperativeId)
      ->sum('balance');
  }

  /**
   * Create a deposit transaction
   */
  public function createDeposit(array $data): SavingTransaction
  {
    return SavingTransaction::create($data);
  }

  /**
   * Get paginated transactions for a member
   */
  public function getPaginatedTransactions(int $memberId, array $filters = [], int $perPage = 10): LengthAwarePaginator
  {
    $query = SavingTransaction::with(['savingAccount.savingType', 'paymentMethod'])
      ->whereHas('savingAccount', function ($q) use ($memberId) {
        $q->where('member_id', $memberId);
      });

    // Apply filters
    if (isset($filters['saving_account_id'])) {
      $query->where('saving_account_id', $filters['saving_account_id']);
    }

    if (isset($filters['transaction_type'])) {
      $query->where('transaction_type', $filters['transaction_type']);
    }

    if (isset($filters['confirmation_status'])) {
      $query->where('confirmation_status', $filters['confirmation_status']);
    }

    if (isset($filters['from_date'])) {
      $query->where('transaction_date', '>=', $filters['from_date']);
    }

    if (isset($filters['to_date'])) {
      $query->where('transaction_date', '<=', $filters['to_date']);
    }

    return $query->orderBy('transaction_date', 'desc')
      ->paginate($perPage);
  }

  /**
   * Get transaction by ID for a specific member
   */
  public function findTransactionByIdAndMember(int $transactionId, int $memberId): ?SavingTransaction
  {
    return SavingTransaction::with(['savingAccount.savingType', 'paymentMethod'])
      ->whereHas('savingAccount', function ($q) use ($memberId) {
        $q->where('member_id', $memberId);
      })
      ->where('id', $transactionId)
      ->first();
  }

  /**
   * Get balance by saving type for a member
   */
  public function getBalanceByType(int $memberId, int $cooperativeId): array
  {
    $balances = SavingAccount::with('savingType')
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
          'account_count' => $accounts->count(),
        ];
      })
      ->values()
      ->toArray();

    return $balances;
  }

  /**
   * Get saving account statistics for a member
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

