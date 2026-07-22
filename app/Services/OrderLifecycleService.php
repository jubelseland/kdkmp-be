<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\OrderOperationException;
use App\Models\Cart;
use App\Models\Member;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Support\Facades\DB;

class OrderLifecycleService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderInventoryService $inventoryService,
    ) {}

    /**
     * Batalkan order milik anggota (hanya status pending/confirmed).
     * Stok dikembalikan secara idempotent di dalam transaksi yang sama.
     */
    public function cancelByMember(Member $member, int $orderId, ?string $reason): Order
    {
        return DB::transaction(function () use ($member, $orderId, $reason): Order {
            $order = $this->orderRepository->findByIdAndMemberForUpdate($orderId, (int) $member->id);

            if (! $order) {
                throw OrderOperationException::notFound('Pesanan tidak ditemukan');
            }

            if (! in_array($order->status, ['pending', 'confirmed'], true)) {
                throw OrderOperationException::unprocessable(
                    'Pesanan tidak dapat dibatalkan karena sudah diproses',
                    'order.cannot_cancel',
                );
            }

            $this->inventoryService->restoreForOrder($order);
            $this->orderRepository->cancel($order, $reason ?? 'Dibatalkan oleh anggota');

            return $order;
        });
    }

    /**
     * Konfirmasi pesanan selesai oleh anggota.
     * Idempotent: order yang sudah completed dikembalikan apa adanya.
     */
    public function confirmDeliveryByMember(Member $member, int $orderId): Order
    {
        return DB::transaction(function () use ($member, $orderId): Order {
            $order = $this->orderRepository->findByIdAndMemberForUpdate($orderId, (int) $member->id);

            if (! $order) {
                throw OrderOperationException::notFound('Pesanan tidak ditemukan');
            }

            return $this->completeDeliveredOrder($order);
        });
    }

    /**
     * Konfirmasi pesanan selesai oleh sistem/admin (mis. auto-complete scheduler).
     */
    public function confirmDelivery(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $lockedOrder) {
                throw OrderOperationException::notFound('Pesanan tidak ditemukan');
            }

            return $this->completeDeliveredOrder($lockedOrder);
        });
    }

    /**
     * Hitung estimasi ongkir sebelum checkout.
     *
     * @param  array{store_id: int|string, delivery_address_id?: int|string|null, destination_latitude?: float|string|null, destination_longitude?: float|string|null, total_weight?: float|string|null, cart_item_ids?: array<int>|null}  $payload
     * @return array{distance: float, base_fee: float, weight_fee: float, total_fee: float, breakdown: array<string, mixed>}
     */
    public function quoteShipping(Member $member, array $payload): array
    {
        if (isset($payload['delivery_address_id'])) {
            $deliveryAddress = MemberAddress::query()
                ->where('id', $payload['delivery_address_id'])
                ->where('member_id', $member->id)
                ->first();

            if (! $deliveryAddress) {
                throw OrderOperationException::notFound(
                    'Alamat pengiriman tidak ditemukan',
                    'order.delivery_address_not_found',
                );
            }

            if (empty($deliveryAddress->latitude) || empty($deliveryAddress->longitude)) {
                throw OrderOperationException::unprocessable(
                    'Koordinat alamat pengiriman belum diatur. Silakan update alamat dengan koordinat GPS.',
                    'order.address_coordinates_missing',
                );
            }

            $destinationLat = (float) $deliveryAddress->latitude;
            $destinationLon = (float) $deliveryAddress->longitude;
        } else {
            $destinationLat = (float) ($payload['destination_latitude'] ?? 0);
            $destinationLon = (float) ($payload['destination_longitude'] ?? 0);
        }

        $totalWeight = $this->resolveTotalWeight($member, $payload);

        return (new DeliveryFeeCalculator)->calculate(
            (int) $payload['store_id'],
            $destinationLat,
            $destinationLon,
            $totalWeight,
        );
    }

    private function completeDeliveredOrder(Order $order): Order
    {
        if ($order->status === 'completed') {
            return $order;
        }

        if (! in_array($order->status, ['on_delivery', 'delivered'], true)) {
            throw OrderOperationException::unprocessable(
                'Pesanan hanya dapat dikonfirmasi saat status on_delivery atau delivered',
                'order.cannot_confirm_delivery',
            );
        }

        $this->orderRepository->confirmDelivery($order);

        return $order;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveTotalWeight(Member $member, array $payload): float
    {
        if (isset($payload['total_weight'])) {
            return (float) $payload['total_weight'];
        }

        if (! isset($payload['delivery_address_id'])) {
            return 0.0;
        }

        $query = Cart::query()
            ->where('member_id', $member->id)
            ->with(['product', 'productUnit']);

        if (! empty($payload['cart_item_ids'])) {
            $query->whereIn('id', $payload['cart_item_ids']);
        }

        return (float) $query->get()->sum(function (Cart $item) {
            $factor = max(1, (int) ($item->productUnit?->conversion_factor ?? 1));

            return ($item->product->weight ?? 0) * ((int) $item->quantity * $factor);
        });
    }
}
