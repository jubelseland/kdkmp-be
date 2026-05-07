<?php

namespace App\Services;

use App\Helpers\NumberGenerator;
use App\Models\Courier;
use App\Models\DeliverySetting;
use App\Models\DeliveryTracking;
use App\Models\Order;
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
}
