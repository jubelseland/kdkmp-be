<?php

namespace App\Repositories;

use App\Models\Order;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class OrderRepository implements OrderRepositoryInterface
{
    /**
     * Get paginated orders for a member
     */
    public function getPaginatedByBuyer(User $buyer, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Order::with([
            'orderDetails.product',
            'paymentMethod',
            'deliveryAddress.village',
            'courier',
            'latestDeliveryTracking',
        ])
            ->ownedBy($buyer)
            ->visibleToMember($filters['status'] ?? null);

        // Apply filters
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['delivery_type'])) {
            $query->where('delivery_type', $filters['delivery_type']);
        }

        if (isset($filters['from_date'])) {
            $query->where('order_date', '>=', $filters['from_date']);
        }

        if (isset($filters['to_date'])) {
            $query->where('order_date', '<=', $filters['to_date']);
        }

        // Filter by product type (grocery, pharmacy, general)
        if (isset($filters['product_type'])) {
            $query->whereHas('orderDetails.product', function ($q) use ($filters) {
                $q->where('type', $filters['product_type']);
            });
        }

        if (! empty($filters['search'])) {
            $this->applySearch($query, $filters['search']);
        }

        return $query->orderBy('order_date', 'desc')
            ->paginate($perPage);
    }

    /**
     * Cari berdasarkan nomor pesanan, nama produk, nama metode bayar, atau nominal total.
     *
     * @param  Builder<Order>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $nominalDigits = $this->nominalSearchDigits($search);

        $query->where(function (Builder $searchQuery) use ($search, $nominalDigits): void {
            $searchQuery->where('order_number', 'like', "%{$search}%")
                ->orWhereHas('orderDetails', function (Builder $detailQuery) use ($search): void {
                    $detailQuery->where('product_name', 'like', "%{$search}%");
                })
                ->orWhereHas('paymentMethod', function (Builder $paymentQuery) use ($search): void {
                    $paymentQuery->where('name', 'like', "%{$search}%");
                });

            if ($nominalDigits !== null) {
                $searchQuery->orWhereRaw(
                    'CAST(CAST(total_amount AS UNSIGNED) AS CHAR) LIKE ?',
                    ["%{$nominalDigits}%"],
                );
            }
        });
    }

    /**
     * Ubah kata kunci nominal ("130000", "130.000", "Rp 130.000,00") menjadi digit saja.
     * Mengembalikan null bila kata kunci bukan nominal, mis. "qris" atau "T303".
     */
    private function nominalSearchDigits(string $search): ?string
    {
        $normalized = preg_replace('/^rp\.?/i', '', trim($search)) ?? '';
        $normalized = preg_replace('/\s+/', '', $normalized) ?? '';
        $normalized = preg_replace('/,\d{1,2}$/', '', $normalized) ?? '';

        if (preg_match('/^\d[\d.]*$/', $normalized) !== 1) {
            return null;
        }

        return str_replace('.', '', $normalized);
    }

    /**
     * Get order by ID for a specific member
     */
    public function findByIdAndBuyer(int $orderId, User $buyer): ?Order
    {
        return Order::with([
            'orderDetails.product',
            'orderDetails.productUnit',
            'orderDetails.store',
            'paymentMethod',
            'deliveryAddress.village',
            'courier',
            'latestDeliveryTracking',
            'deliveryTrackings.courier',
        ])
            ->where('id', $orderId)
            ->ownedBy($buyer)
            ->first();
    }

    /**
     * Get order by ID for a specific member with a pessimistic lock.
     * Must be called inside a database transaction.
     */
    public function findByIdAndBuyerForUpdate(int $orderId, User $buyer): ?Order
    {
        return Order::query()
            ->where('id', $orderId)
            ->ownedBy($buyer)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Create a new order from cart
     */
    public function createFromCart(array $data): Order
    {
        return Order::create($data);
    }

    /**
     * Cancel an order
     */
    public function cancel(Order $order, ?string $reason = null): bool
    {
        return $order->update([
            'status' => 'cancelled',
            'cancellation_reason' => $reason,
        ]);
    }

    /**
     * Confirm delivery of an order
     * If order status is still 'on_delivery', it will be updated to 'delivered' first
     * to ensure total_deliveries is incremented, then to 'completed'
     */
    public function confirmDelivery(Order $order): bool
    {
        // If status is still 'on_delivery', update to 'delivered' first
        // This ensures total_deliveries is incremented before going to 'completed'
        if ($order->status === 'on_delivery' && $order->courier_id) {
            // Update order status to 'delivered' first (this will trigger total_deliveries increment via OrderObserver)
            $order->update([
                'status' => 'delivered',
            ]);
            // Refresh to get updated status
            $order->refresh();
        }

        // Now update to completed
        return $order->update([
            'status' => 'completed',
            'completed_date' => now()->toDateString(),
        ]);
    }

    /**
     * Get order statistics for a member
     */
    public function getMemberStatistics(int $memberId): array
    {
        $stats = Order::where('member_id', $memberId)
            ->select(
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending_count'),
                DB::raw('SUM(CASE WHEN status = "confirmed" THEN 1 ELSE 0 END) as confirmed_count'),
                DB::raw('SUM(CASE WHEN status = "processing" THEN 1 ELSE 0 END) as processing_count'),
                DB::raw('SUM(CASE WHEN status = "shipped" THEN 1 ELSE 0 END) as shipped_count'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as completed_count'),
                DB::raw('SUM(CASE WHEN status = "cancelled" THEN 1 ELSE 0 END) as cancelled_count'),
                DB::raw('SUM(CASE WHEN status = "completed" THEN total_amount ELSE 0 END) as total_spent')
            )
            ->first();

        return [
            'total_orders' => (int) $stats->total_orders,
            'pending_count' => (int) $stats->pending_count,
            'confirmed_count' => (int) $stats->confirmed_count,
            'processing_count' => (int) $stats->processing_count,
            'shipped_count' => (int) $stats->shipped_count,
            'completed_count' => (int) $stats->completed_count,
            'cancelled_count' => (int) $stats->cancelled_count,
            'total_spent' => (float) $stats->total_spent,
        ];
    }

    /**
     * Get pending orders for a member
     */
    public function getPendingByMember(int $memberId): Collection
    {
        return Order::with(['orderDetails.product', 'orderDetails.productUnit', 'paymentMethod'])
            ->where('member_id', $memberId)
            ->where('status', 'pending')
            ->orderBy('order_date', 'desc')
            ->get();
    }

    /**
     * Get completed orders for a member
     */
    public function getCompletedByMember(int $memberId): Collection
    {
        return Order::with(['orderDetails.product', 'orderDetails.productUnit', 'paymentMethod'])
            ->where('member_id', $memberId)
            ->where('status', 'completed')
            ->orderBy('completed_date', 'desc')
            ->get();
    }
}
