<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\CourierEducationContent;
use App\Models\CourierWallet;
use App\Models\CourierWalletTransaction;
use App\Models\CourierWithdrawal;
use App\Models\Order;
use App\Repositories\Contracts\CourierRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

class CourierRepository implements CourierRepositoryInterface
{
    public function findByUserId(int $userId): ?Courier
    {
        return Courier::query()->where('user_id', $userId)->first();
    }

    public function getPaginatedOrdersByCourier(int $courierId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Order::query()
            ->where('courier_id', $courierId)
            ->with([
                'member:id,full_name,phone',
                'deliveryAddress',
                'orderDetails.store:id,name,address,phone,latitude,longitude',
                'latestDeliveryTracking',
                'paymentMethod:id,name,type',
            ])
            ->orderByDesc('created_at');

        if (! empty($filters['status'])) {
            $query->whereHas('latestDeliveryTracking', function ($q) use ($filters): void {
                $q->where('status', $filters['status']);
            });
        }

        if (! empty($filters['payment_method_type'])) {
            $query->whereHas('paymentMethod', function ($q) use ($filters): void {
                $q->where('type', $filters['payment_method_type']);
            });
        }

        if (! empty($filters['from_date'])) {
            $query->whereDate('created_at', '>=', $filters['from_date']);
        }

        if (! empty($filters['to_date'])) {
            $query->whereDate('created_at', '<=', $filters['to_date']);
        }

        return $query->paginate($perPage);
    }

    public function findOrderByIdAndCourier(int $orderId, int $courierId): ?Order
    {
        return Order::query()
            ->where('courier_id', $courierId)
            ->with([
                'member:id,full_name,phone',
                'deliveryAddress',
                'orderDetails.product:id,name',
                'orderDetails.store:id,name,address,phone,latitude,longitude',
                'latestDeliveryTracking',
                'paymentMethod:id,name,type',
                'deliveryTrackings',
            ])
            ->find($orderId);
    }

    public function getPaginatedWalletTransactions(CourierWallet $wallet, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $wallet->transactions()->orderByDesc('created_at');

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['reference_type'])) {
            $query->where('reference_type', $filters['reference_type']);
        }

        if (! empty($filters['start_date'])) {
            $query->whereDate('created_at', '>=', $filters['start_date']);
        }

        if (! empty($filters['end_date'])) {
            $query->whereDate('created_at', '<=', $filters['end_date']);
        }

        $transactions = $query->paginate($perPage);
        $this->hydrateWalletTransactionReferences($transactions->getCollection());

        return $transactions;
    }

    public function getPaginatedWithdrawalsByCourier(int $courierId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = CourierWithdrawal::query()
            ->with('courierBank')
            ->where('courier_id', $courierId)
            ->orderByDesc('created_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->paginate($perPage);
    }

    public function getBankAccountsByCourier(int $courierId): Collection
    {
        return CourierBankAccount::query()
            ->where('courier_id', $courierId)
            ->orderByDesc('is_primary')
            ->orderByDesc('created_at')
            ->get();
    }

    public function findBankAccountByIdAndCourier(int $bankAccountId, int $courierId): ?CourierBankAccount
    {
        return CourierBankAccount::query()
            ->whereKey($bankAccountId)
            ->where('courier_id', $courierId)
            ->first();
    }

    public function isBankAccountUsedInWithdrawal(int $bankAccountId): bool
    {
        return CourierWithdrawal::query()
            ->where('courier_bank_id', $bankAccountId)
            ->exists();
    }

    public function findDuplicateBankAccount(
        int $courierId,
        string $bankName,
        string $accountNumber,
        ?int $exceptId = null,
    ): ?CourierBankAccount {
        $query = CourierBankAccount::query()
            ->where('courier_id', $courierId)
            ->where('bank_name', $bankName)
            ->where('account_number', $accountNumber);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        return $query->first();
    }

    public function getPaginatedEducationContents(int $cooperativeId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = CourierEducationContent::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('status', CourierEducationContent::STATUS_PUBLISHED)
            ->with('author:id,name')
            ->orderByDesc('published_at');

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%');
            });
        }

        return $query->paginate($perPage);
    }

    public function findPublishedEducationContent(int $contentId, int $cooperativeId): ?CourierEducationContent
    {
        return CourierEducationContent::query()
            ->whereKey($contentId)
            ->where('cooperative_id', $cooperativeId)
            ->where('status', CourierEducationContent::STATUS_PUBLISHED)
            ->with('author:id,name')
            ->first();
    }

    public function getCourierStatistics(int $courierId): array
    {
        $courier = Courier::query()->find($courierId);
        if (! $courier) {
            return [];
        }

        $wallet = $courier->getOrCreateWallet();

        $orderStats = Order::query()
            ->where('courier_id', $courierId)
            ->selectRaw('COUNT(*) as total_orders')
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_orders")
            ->selectRaw("SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders")
            ->selectRaw("SUM(CASE WHEN status = 'on_delivery' THEN 1 ELSE 0 END) as on_delivery_orders")
            ->first();

        $totalEarnedThisMonth = $wallet->transactions()
            ->where('type', 'credit')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('amount');

        $totalEarnedThisWeek = $wallet->transactions()
            ->where('type', 'credit')
            ->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->sum('amount');

        $withdrawalStats = CourierWithdrawal::query()
            ->where('courier_id', $courierId)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status IN ('requested', 'approved') THEN 1 ELSE 0 END) as pending")
            ->first();

        $pendingWithdrawalsAmount = $wallet->getPendingWithdrawalsTotal();

        $recentDeliveries = Order::query()
            ->where('courier_id', $courierId)
            ->where('status', 'completed')
            ->where('completed_date', '>=', now()->subDays(7))
            ->count();

        return [
            'total_deliveries' => (int) $courier->total_deliveries,
            'total_orders' => (int) ($orderStats?->total_orders ?? 0),
            'completed_orders' => (int) ($orderStats?->completed_orders ?? 0),
            'delivered_orders' => (int) ($orderStats?->delivered_orders ?? 0),
            'on_delivery_orders' => (int) ($orderStats?->on_delivery_orders ?? 0),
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
                'total' => (int) ($withdrawalStats?->total ?? 0),
                'pending' => (int) ($withdrawalStats?->pending ?? 0),
                'pending_amount' => (int) $pendingWithdrawalsAmount,
            ],
            'recent_activity' => [
                'deliveries_last_7_days' => $recentDeliveries,
            ],
        ];
    }

    /**
     * @param  SupportCollection<int, CourierWalletTransaction>  $transactions
     */
    private function hydrateWalletTransactionReferences(SupportCollection $transactions): void
    {
        $orderIds = $transactions
            ->where('reference_type', 'order')
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();

        $withdrawalIds = $transactions
            ->where('reference_type', 'withdrawal')
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();

        $orders = $orderIds->isNotEmpty()
            ? Order::query()->whereIn('id', $orderIds)->get(['id', 'order_number', 'delivery_fee'])->keyBy('id')
            : collect();

        $withdrawals = $withdrawalIds->isNotEmpty()
            ? CourierWithdrawal::query()->whereIn('id', $withdrawalIds)->get(['id', 'withdrawal_number', 'amount'])->keyBy('id')
            : collect();

        foreach ($transactions as $transaction) {
            if ($transaction->reference_type === 'order' && $transaction->reference_id) {
                $transaction->setRelation('referencedOrder', $orders->get($transaction->reference_id));
            }

            if ($transaction->reference_type === 'withdrawal' && $transaction->reference_id) {
                $transaction->setRelation('referencedWithdrawal', $withdrawals->get($transaction->reference_id));
            }
        }
    }
}
