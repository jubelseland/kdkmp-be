<?php

namespace App\Repositories\Contracts;

use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface OrderRepositoryInterface
{
    /**
     * Get paginated orders for a member
     */
    public function getPaginatedByMember(int $memberId, array $filters = [], int $perPage = 10): LengthAwarePaginator;

    /**
     * Get order by ID for a specific member
     */
    public function findByIdAndMember(int $orderId, int $memberId): ?Order;

    /**
     * Get order by ID for a specific member with a pessimistic lock (lockForUpdate).
     * Must be called inside a database transaction.
     */
    public function findByIdAndMemberForUpdate(int $orderId, int $memberId): ?Order;

    /**
     * Create a new order from cart
     */
    public function createFromCart(array $data): Order;

    /**
     * Cancel an order
     */
    public function cancel(Order $order, ?string $reason = null): bool;

    /**
     * Confirm delivery of an order
     */
    public function confirmDelivery(Order $order): bool;

    /**
     * Get order statistics for a member
     */
    public function getMemberStatistics(int $memberId): array;

    /**
     * Get pending orders for a member
     */
    public function getPendingByMember(int $memberId): Collection;

    /**
     * Get completed orders for a member
     */
    public function getCompletedByMember(int $memberId): Collection;
}
