<?php

namespace App\Services\Settlement;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrderPaymentSettlementService
{
    public function confirmPayment(Order $order, ?int $processedById = null): Order
    {
        return DB::transaction(function () use ($order, $processedById): Order {
            $order->refresh();

            // Uang yang masuk terlambat (mis. VA dibayar saat barang sedang diantar) tidak boleh memundurkan status.
            if (in_array($order->status, ['confirmed', 'processed', 'on_delivery', 'delivered', 'completed'], true)) {
                return $order;
            }

            if ($order->status === 'cancelled') {
                throw new RuntimeException('Pesanan sudah dibatalkan dan tidak dapat dikonfirmasi pembayarannya.');
            }

            $order->update([
                'status' => 'confirmed',
                'confirmation_date' => now(),
                'processed_by' => $processedById ?? $order->processed_by,
            ]);

            return $order->fresh();
        });
    }
}
