<?php

namespace App\Observers;

use App\Models\DeliveryTracking;
use App\Models\Order;
use App\Services\NotificationService;

class DeliveryTrackingObserver
{
  /**
   * Handle the DeliveryTracking "created" event.
   */
  public function created(DeliveryTracking $deliveryTracking): void
  {
    // When delivery tracking status is 'delivered', update order status
    if ($deliveryTracking->status === DeliveryTracking::STATUS_DELIVERED) {
      $order = $deliveryTracking->order;

      // Only update order status if it's not already 'delivered' or 'completed'
      // This prevents double counting and ensures we only update once
      if ($order && !in_array($order->status, ['delivered', 'completed'], true)) {
        $order->update([
          'status' => 'delivered',
        ]);
        // OrderObserver will handle the total_deliveries increment
      }
    }

    // Send notification to member when delivery is put on hold
    if ($deliveryTracking->status === DeliveryTracking::STATUS_ON_HOLD) {
      $order = $deliveryTracking->order;
      if ($order) {
        NotificationService::notifyMemberOrderOnHold($order, $deliveryTracking->notes);
      }
    }
  }

  /**
   * Handle the DeliveryTracking "updated" event.
   */
  public function updated(DeliveryTracking $deliveryTracking): void
  {
    // When delivery tracking status becomes 'delivered', update order status
    if (
      $deliveryTracking->isDirty('status')
      && $deliveryTracking->status === DeliveryTracking::STATUS_DELIVERED
    ) {

      $order = $deliveryTracking->order;

      // Only update order status if it's not already 'delivered' or 'completed'
      // This prevents double counting and ensures we only update once
      if ($order && !in_array($order->status, ['delivered', 'completed'], true)) {
        $order->update([
          'status' => 'delivered',
        ]);
        // OrderObserver will handle the total_deliveries increment
      }
    }
  }
}
