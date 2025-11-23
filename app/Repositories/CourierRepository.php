<?php

namespace App\Repositories;

use App\Models\Courier;
use App\Models\Order;
use App\Models\CourierWithdrawal;
use App\Models\CourierBankAccount;
use App\Repositories\Contracts\CourierRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class CourierRepository implements CourierRepositoryInterface
{
    /**
     * Get courier by user ID
     */
    public function findByUserId(int $userId): ?Courier
    {
        return Courier::where('user_id', $userId)->first();
    }

    /**
     * Get paginated orders for a courier
     */
    public function getPaginatedOrdersByCourier(int $courierId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Order::where('courier_id', $courierId)
            ->with([
                'member',
                'deliveryAddress',
                'orderDetails.product',
                'latestDeliveryTracking',
            ])
            ->orderBy('created_at', 'desc');

        // Filter by delivery tracking status if provided
        if (isset($filters['status'])) {
            $query->whereHas('latestDeliveryTracking', function ($q) use ($filters) {
                $q->where('status', $filters['status']);
            });
        }

        return $query->paginate($perPage);
    }

    /**
     * Get order by ID for a specific courier
     */
    public function findOrderByIdAndCourier(int $orderId, int $courierId): ?Order
    {
        return Order::where('courier_id', $courierId)
            ->with([
                'member',
                'deliveryAddress',
                'orderDetails.product',
                'deliveryTrackings',
            ])
            ->find($orderId);
    }

    /**
     * Get paginated withdrawals for a courier
     */
    public function getPaginatedWithdrawalsByCourier(int $courierId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = CourierWithdrawal::with('courierBank')
            ->where('courier_id', $courierId)
            ->orderBy('created_at', 'desc');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->paginate($perPage);
    }

    /**
     * Get all bank accounts for a courier
     */
    public function getBankAccountsByCourier(int $courierId): Collection
    {
        return CourierBankAccount::where('courier_id', $courierId)
            ->orderBy('is_primary', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Find bank account by ID for a specific courier
     */
    public function findBankAccountByIdAndCourier(int $bankAccountId, int $courierId): ?CourierBankAccount
    {
        return CourierBankAccount::where('id', $bankAccountId)
            ->where('courier_id', $courierId)
            ->first();
    }

    /**
     * Check if bank account is used in any withdrawal
     */
    public function isBankAccountUsedInWithdrawal(int $bankAccountId): bool
    {
        return CourierWithdrawal::where('courier_bank_id', $bankAccountId)->exists();
    }
}
