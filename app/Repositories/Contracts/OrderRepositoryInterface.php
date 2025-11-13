<?php

namespace App\Repositories\Contracts;

use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface OrderRepositoryInterface
{
  /**
   * Get paginated orders for a member
   *
   * @param int $memberId
   * @param array $filters
   * @param int $perPage
   * @return LengthAwarePaginator
   */
  public function getPaginatedByMember(int $memberId, array $filters = [], int $perPage = 10): LengthAwarePaginator;

  /**
   * Get order by ID for a specific member
   *
   * @param int $orderId
   * @param int $memberId
   * @return Order|null
   */
  public function findByIdAndMember(int $orderId, int $memberId): ?Order;

  /**
   * Create a new order from cart
   *
   * @param array $data
   * @return Order
   */
  public function createFromCart(array $data): Order;

  /**
   * Cancel an order
   *
   * @param Order $order
   * @param string|null $reason
   * @return bool
   */
  public function cancel(Order $order, ?string $reason = null): bool;

  /**
   * Confirm delivery of an order
   *
   * @param Order $order
   * @return bool
   */
  public function confirmDelivery(Order $order): bool;

  /**
   * Get order statistics for a member
   *
   * @param int $memberId
   * @return array
   */
  public function getMemberStatistics(int $memberId): array;

  /**
   * Get pending orders for a member
   *
   * @param int $memberId
   * @return Collection
   */
  public function getPendingByMember(int $memberId): Collection;

  /**
   * Get completed orders for a member
   *
   * @param int $memberId
   * @return Collection
   */
  public function getCompletedByMember(int $memberId): Collection;
}

