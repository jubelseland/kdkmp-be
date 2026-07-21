<?php

namespace App\Repositories;

use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\CourierWithdrawal;
use App\Models\Order;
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
                'deliveryAddress.village',
                'orderDetails.product',
                'orderDetails.store',
                'latestDeliveryTracking',
                'paymentMethod',
            ])
            ->orderBy('created_at', 'desc');

        // Filter by delivery tracking status if provided
        if (isset($filters['status'])) {
            $query->whereHas('latestDeliveryTracking', function ($q) use ($filters) {
                $q->where('status', $filters['status']);
            });
        }

        // Filter by payment method type (e.g., 'cash' for COD)
        if (isset($filters['payment_method_type'])) {
            $query->whereHas('paymentMethod', function ($q) use ($filters) {
                $q->where('type', $filters['payment_method_type']);
            });
        }

        // Filter by date range
        if (isset($filters['from_date'])) {
            $query->whereDate('created_at', '>=', $filters['from_date']);
        }

        if (isset($filters['to_date'])) {
            $query->whereDate('created_at', '<=', $filters['to_date']);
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
                'deliveryAddress.village',
                'orderDetails.product',
                'orderDetails.store',
                'latestDeliveryTracking',
                'paymentMethod',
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

    /**
     * Get statistics for a courier
     */
    public function getCourierStatistics(int $courierId): array
    {
        $courier = Courier::find($courierId);
        if (! $courier) {
            return [];
        }

        $wallet = $courier->getOrCreateWallet();

        // Get orders statistics
        $totalOrders = Order::where('courier_id', $courierId)->count();
        $completedOrders = Order::where('courier_id', $courierId)
            ->where('status', 'completed')
            ->count();
        $deliveredOrders = Order::where('courier_id', $courierId)
            ->where('status', 'delivered')
            ->count();
        $onDeliveryOrders = Order::where('courier_id', $courierId)
            ->where('status', 'on_delivery')
            ->count();

        // Get earnings statistics (from wallet transactions)
        $totalEarnedThisMonth = $wallet->transactions()
            ->where('type', 'credit')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('amount');

        $totalEarnedThisWeek = $wallet->transactions()
            ->where('type', 'credit')
            ->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->sum('amount');

        // Get withdrawals statistics
        $totalWithdrawals = CourierWithdrawal::where('courier_id', $courierId)->count();
        $pendingWithdrawals = CourierWithdrawal::where('courier_id', $courierId)
            ->whereIn('status', ['requested', 'approved'])
            ->count();
        $pendingWithdrawalsAmount = $wallet->getPendingWithdrawalsTotal();

        // Get recent activity (last 7 days)
        $recentDeliveries = Order::where('courier_id', $courierId)
            ->where('status', 'completed')
            ->where('completed_date', '>=', now()->subDays(7))
            ->count();

        return [
            'total_deliveries' => (int) $courier->total_deliveries,
            'total_orders' => $totalOrders,
            'completed_orders' => $completedOrders,
            'delivered_orders' => $deliveredOrders,
            'on_delivery_orders' => $onDeliveryOrders,
            'wallet' => [
                'balance' => (int) $wallet->balance,
                'available_balance' => (int) $wallet->getAvailableBalance(),
                'pending_withdrawals' => (int) $pendingWithdrawalsAmount,
                'total_earned' => (int) $wallet->total_earned,
                'total_withdrawn' => (int) $wallet->total_withdrawn,
                'earned_this_month' => (int) $totalEarnedThisMonth,
                'earned_this_week' => (int) $totalEarnedThisWeek,
            ],
            'withdrawals' => [
                'total' => $totalWithdrawals,
                'pending' => $pendingWithdrawals,
                'pending_amount' => (int) $pendingWithdrawalsAmount,
            ],
            'recent_activity' => [
                'deliveries_last_7_days' => $recentDeliveries,
            ],
        ];
    }
}
