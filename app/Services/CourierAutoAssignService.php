<?php

namespace App\Services;

use App\Exceptions\OrderOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Courier;
use App\Models\DeliverySetting;
use App\Models\DeliveryTracking;
use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CourierAutoAssignService
{
    /**
     * Pick best courier candidate for the order.
     */
    public function pickCourierForOrder(Order $order): ?Courier
    {
        return Courier::query()
            ->where('cooperative_id', $order->cooperative_id)
            ->where('is_active', true)
            ->where('is_available', true)
            ->withCount([
                'orders as active_orders_count' => function ($query) {
                    $query->whereIn('status', ['processed', 'on_delivery'])
                        ->where('delivery_type', 'delivery');
                },
            ])
            ->withMax([
                'orders as last_assigned_at' => function ($query) {
                    $query->where('delivery_type', 'delivery');
                },
            ], 'courier_assigned_at')
            ->orderBy('active_orders_count')
            ->orderByRaw('CASE WHEN last_assigned_at IS NULL THEN 0 ELSE 1 END ASC')
            ->orderBy('last_assigned_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Auto-assign courier if delivery setting allows it.
     */
    public function autoAssign(Order $order): bool
    {
        if ($order->delivery_type !== 'delivery' || ! empty($order->courier_id)) {
            Log::info("CourierAutoAssignService: Skip auto assign for order #{$order->id} (delivery_type={$order->delivery_type}, courier_id=".($order->courier_id ?? 'null').')');

            return false;
        }

        $deliverySetting = DeliverySetting::query()
            ->where('cooperative_id', $order->cooperative_id)
            ->where('is_active', true)
            ->first();

        if (! $deliverySetting || ! $deliverySetting->auto_assign_enabled) {
            Log::info("CourierAutoAssignService: Auto assign disabled or setting not found for cooperative #{$order->cooperative_id}");

            return false;
        }

        if ($deliverySetting->auto_assign_mode !== DeliverySetting::AUTO_ASSIGN_MODE_ROUND_ROBIN) {
            Log::warning("CourierAutoAssignService: Unsupported auto assign mode '{$deliverySetting->auto_assign_mode}' for order #{$order->id}");

            return false;
        }

        $courier = $this->pickCourierForOrder($order);
        if (! $courier) {
            Log::info("CourierAutoAssignService: No available courier candidate for order #{$order->id}");

            return false;
        }

        return $this->assignOrderToCourier($order, $courier, 'Auto assign (round robin)');
    }

    /**
     * Assign specific courier to order and create initial tracking.
     */
    public function assignOrderToCourier(Order $order, Courier $courier, string $notes = 'Driver ditugaskan untuk pengiriman pesanan'): bool
    {
        return DB::transaction(function () use ($order, $courier, $notes) {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder || ! empty($lockedOrder->courier_id)) {
                return false;
            }

            if (empty($lockedOrder->tracking_number)) {
                $lockedOrder->tracking_number = NumberGenerator::generateTrackingNumber($lockedOrder->cooperative_id);
            }

            $lockedOrder->courier_id = $courier->id;
            $lockedOrder->courier_assigned_at = now();

            if ($lockedOrder->status === 'processed') {
                $lockedOrder->status = 'on_delivery';
                if (empty($lockedOrder->delivery_date)) {
                    $lockedOrder->delivery_date = now()->toDateString();
                }
            }

            $lockedOrder->save();

            DeliveryTracking::create([
                'order_id' => $lockedOrder->id,
                'courier_id' => $courier->id,
                'status' => DeliveryTracking::STATUS_ASSIGNED,
                'notes' => $notes,
            ]);

            $this->sendNewOrderNotification($lockedOrder, $courier);

            Log::info("CourierAutoAssignService: Courier #{$courier->id} assigned to order #{$lockedOrder->id}");

            return true;
        });
    }

    /**
     * Active couriers eligible for reassignment, keyed by id => "Name (code)".
     *
     * @return array<int, string>
     */
    public function eligibleCouriersForReassign(Order $order): array
    {
        if (! $order->cooperative_id) {
            return [];
        }

        $query = Courier::query()
            ->where('cooperative_id', $order->cooperative_id)
            ->where('is_active', true);

        $latestStatus = DeliveryTracking::getLatestStatusForOrder((int) $order->id);
        $currentCourierId = $order->courier_id ? (int) $order->courier_id : null;

        if ($latestStatus !== DeliveryTracking::STATUS_ON_HOLD) {
            if ($currentCourierId) {
                $query->where('id', '!=', $currentCourierId);
            }

            $onHoldCourierIds = $this->onHoldCourierIdsForOrder((int) $order->id);
            if ($onHoldCourierIds !== []) {
                $query->whereNotIn('id', $onHoldCourierIds);
            }
        }

        return $query->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Courier $courier): array => [
                $courier->id => $courier->name.' ('.$courier->code.')',
            ])
            ->all();
    }

    public function assertCourierEligibleForReassign(Order $order, int $newCourierId): void
    {
        $latestStatus = DeliveryTracking::getLatestStatusForOrder((int) $order->id);

        if ($latestStatus === DeliveryTracking::STATUS_ON_HOLD) {
            return;
        }

        if ($order->courier_id && (int) $order->courier_id === $newCourierId) {
            throw OrderOperationException::unprocessable(
                'Driver baru tidak boleh sama dengan driver saat ini.',
                'order.courier_same_as_current',
            );
        }

        $hasOnHoldTracking = DeliveryTracking::query()
            ->where('order_id', $order->id)
            ->where('courier_id', $newCourierId)
            ->where('status', DeliveryTracking::STATUS_ON_HOLD)
            ->exists();

        if ($hasOnHoldTracking) {
            throw OrderOperationException::unprocessable(
                'Driver ini tidak dapat di-assign kembali karena sebelumnya telah membuat status on_hold untuk pesanan ini.',
                'order.courier_previously_on_hold',
            );
        }
    }

    /**
     * @return array{order: Order, old_courier: Courier, new_courier: Courier, message: string}
     */
    public function reassignOrderToCourier(Order $order, int $newCourierId, ?string $reason = null): array
    {
        $reason = filled($reason) ? (string) $reason : 'Reassign driver';

        return DB::transaction(function () use ($order, $newCourierId, $reason): array {
            /** @var Order|null $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder) {
                throw OrderOperationException::notFound('Pesanan tidak ditemukan');
            }

            $oldCourierId = $lockedOrder->courier_id ? (int) $lockedOrder->courier_id : null;

            if (! $oldCourierId) {
                throw OrderOperationException::unprocessable(
                    'Pesanan belum memiliki driver',
                    'order.courier_missing',
                );
            }

            $this->assertCourierEligibleForReassign($lockedOrder, $newCourierId);

            $oldCourier = Courier::query()->find($oldCourierId);
            $newCourier = Courier::query()
                ->whereKey($newCourierId)
                ->where('cooperative_id', $lockedOrder->cooperative_id)
                ->where('is_active', true)
                ->first();

            if (! $oldCourier) {
                throw OrderOperationException::notFound(
                    'Driver saat ini tidak ditemukan',
                    'order.current_courier_not_found',
                );
            }

            if (! $newCourier) {
                throw OrderOperationException::notFound(
                    'Driver baru tidak ditemukan',
                    'order.new_courier_not_found',
                );
            }

            $lockedOrder->courier_id = $newCourier->id;
            $lockedOrder->courier_assigned_at = now();
            $lockedOrder->courier_notes = $reason;
            $lockedOrder->save();

            DeliveryTracking::query()->create([
                'order_id' => $lockedOrder->id,
                'courier_id' => $newCourier->id,
                'status' => DeliveryTracking::STATUS_ASSIGNED,
                'notes' => "Reassign dari driver {$oldCourier->name} ({$oldCourier->code}). Alasan: {$reason}",
            ]);

            $this->sendReassignNotification($lockedOrder, $newCourier);

            $message = "Driver diganti dari {$oldCourier->name} ({$oldCourier->code}) menjadi {$newCourier->name} ({$newCourier->code}) untuk pesanan {$lockedOrder->order_number}";
            if ($reason !== '') {
                $message .= ". Alasan: {$reason}";
            }

            Log::info("CourierAutoAssignService: Order #{$lockedOrder->id} reassigned from courier #{$oldCourier->id} to #{$newCourier->id}");

            return [
                'order' => $lockedOrder->fresh(),
                'old_courier' => $oldCourier,
                'new_courier' => $newCourier,
                'message' => $message,
            ];
        });
    }

    /**
     * @return list<int>
     */
    private function onHoldCourierIdsForOrder(int $orderId): array
    {
        /** @var Collection<int, int|string> $ids */
        $ids = DeliveryTracking::query()
            ->where('order_id', $orderId)
            ->where('status', DeliveryTracking::STATUS_ON_HOLD)
            ->distinct()
            ->pluck('courier_id');

        return $ids
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    private function sendNewOrderNotification(Order $order, Courier $courier): void
    {
        if (! $courier->fcm_token) {
            return;
        }

        try {
            app(FirebaseService::class)->sendNotification(
                $courier->fcm_token,
                'Pesanan Baru Masuk!',
                "Hai {$courier->name}, kamu baru saja menerima tugas pengiriman baru untuk pesanan #{$order->order_number}. Segera cek aplikasi!",
                [
                    'order_id' => (string) $order->id,
                    'type' => 'NEW_ORDER',
                ]
            );
        } catch (\Throwable $e) {
            Log::error("CourierAutoAssignService: Failed to send courier notification. Error: {$e->getMessage()}");
        }
    }

    private function sendReassignNotification(Order $order, Courier $courier): void
    {
        if (! $courier->fcm_token) {
            return;
        }

        try {
            app(FirebaseService::class)->sendNotification(
                $courier->fcm_token,
                'Tugas Pengiriman Baru (Reassign)!',
                "Hai {$courier->name}, pesanan #{$order->order_number} dialihkan kepadamu. Segera proses ya!",
                [
                    'order_id' => (string) $order->id,
                    'type' => 'NEW_ORDER',
                ]
            );
        } catch (\Throwable $e) {
            Log::error('CourierAutoAssignService: Failed to send reassign notification. Error: '.$e->getMessage());
        }
    }
}
