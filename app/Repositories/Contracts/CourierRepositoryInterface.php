<?php

namespace App\Repositories\Contracts;

use App\Models\Courier;
use App\Models\Order;
use App\Models\CourierWithdrawal;
use App\Models\CourierBankAccount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface CourierRepositoryInterface
{
    /**
     * Get courier by user ID
     *
     * @param int $userId
     * @return Courier|null
     */
    public function findByUserId(int $userId): ?Courier;

    /**
     * Get paginated orders for a courier
     *
     * @param int $courierId
     * @param array $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function getPaginatedOrdersByCourier(int $courierId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get order by ID for a specific courier
     *
     * @param int $orderId
     * @param int $courierId
     * @return Order|null
     */
    public function findOrderByIdAndCourier(int $orderId, int $courierId): ?Order;

    /**
     * Get paginated withdrawals for a courier
     *
     * @param int $courierId
     * @param array $filters
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function getPaginatedWithdrawalsByCourier(int $courierId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * Get all bank accounts for a courier
     *
     * @param int $courierId
     * @return Collection
     */
    public function getBankAccountsByCourier(int $courierId): Collection;

    /**
     * Find bank account by ID for a specific courier
     *
     * @param int $bankAccountId
     * @param int $courierId
     * @return CourierBankAccount|null
     */
    public function findBankAccountByIdAndCourier(int $bankAccountId, int $courierId): ?CourierBankAccount;

    /**
     * Check if bank account is used in any withdrawal
     *
     * @param int $bankAccountId
     * @return bool
     */
    public function isBankAccountUsedInWithdrawal(int $bankAccountId): bool;

    /**
     * Get statistics for a courier
     *
     * @param int $courierId
     * @return array
     */
    public function getCourierStatistics(int $courierId): array;
}
