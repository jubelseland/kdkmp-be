<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\OrderOperationException;
use App\Models\Cart;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Models\User;
use App\Repositories\Contracts\OrderRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OrderLifecycleService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderInventoryService $inventoryService,
    ) {}

    /**
     * Batalkan order milik anggota (hanya status pending; pesanan lunas lewat admin).
     * Selama pembayaran gabungan belum diverifikasi, seluruh checkout ikut batal.
     * Stok dikembalikan secara idempotent di dalam transaksi yang sama.
     */
    public function cancelByMember(User $buyer, int $orderId, ?string $reason): Order
    {
        return DB::transaction(function () use ($buyer, $orderId, $reason): Order {
            $order = $this->orderRepository->findByIdAndBuyerForUpdate($orderId, $buyer);

            if (! $order) {
                throw OrderOperationException::notFound('Pesanan tidak ditemukan');
            }

            if ($order->status !== 'pending') {
                throw OrderOperationException::unprocessable(
                    $order->status === 'confirmed'
                        ? 'Pesanan sudah dibayar. Hubungi admin koperasi untuk membatalkannya.'
                        : 'Pesanan tidak dapat dibatalkan karena sudah diproses',
                    'order.cannot_cancel',
                );
            }

            // Selama VA masih aktif anggota masih bisa membayar; pesanan batal otomatis saat VA kedaluwarsa.
            if ($order->hasLiveVirtualAccount()) {
                throw OrderOperationException::unprocessable(
                    'Virtual Account pesanan ini masih aktif. Pesanan batal otomatis bila tidak dibayar sampai kedaluwarsa.',
                    'order.cannot_cancel',
                );
            }

            $reason ??= 'Dibatalkan oleh anggota';

            foreach ($order->unverifiedCheckoutSiblings() as $sibling) {
                $this->inventoryService->restoreForOrder($sibling);
                $this->orderRepository->cancel($sibling, $reason);
            }

            $this->inventoryService->restoreForOrder($order);
            $this->orderRepository->cancel($order, $reason);

            return $order;
        });
    }

    /**
     * Konfirmasi pesanan selesai oleh anggota.
     * Idempotent: order yang sudah completed dikembalikan apa adanya.
     */
    public function confirmDeliveryByMember(User $buyer, int $orderId): Order
    {
        return DB::transaction(function () use ($buyer, $orderId): Order {
            $order = $this->orderRepository->findByIdAndBuyerForUpdate($orderId, $buyer);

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
     * Admin mengonfirmasi pembayaran & memproses pesanan (pending/confirmed → processed).
     * Satu transfer gabungan diverifikasi sekali untuk seluruh checkout.
     */
    public function approveByAdmin(Order $order, ?int $processedById = null): Order
    {
        $processedById ??= Auth::id();

        return DB::transaction(function () use ($order, $processedById): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($order->status, ['pending', 'confirmed'], true)) {
                throw OrderOperationException::unprocessable(
                    'Pesanan hanya dapat dikonfirmasi saat status pending atau confirmed.',
                    'order.cannot_approve',
                );
            }

            if ($order->status === 'pending' && $order->hasLiveVirtualAccount()) {
                throw OrderOperationException::unprocessable(
                    'Virtual Account pesanan ini belum dibayar. Pesanan terkonfirmasi otomatis setelah pembayaran masuk.',
                    'order.cannot_approve',
                );
            }

            $order->loadMissing('paymentMethod');

            // Metode otomatis: pesanan baru berstatus confirmed setelah uang masuk. Yang masih pending berarti belum
            // dibayar (VA belum dibuat, gagal, atau kedaluwarsa), jadi tidak boleh diproses admin.
            if ($order->status === 'pending' && $order->paymentMethod?->isAutomatic()) {
                throw OrderOperationException::unprocessable(
                    'Pesanan ini dibayar lewat Virtual Account yang belum dibuat atau belum dibayar. Pesanan baru bisa diproses setelah pembayaran masuk.',
                    'order.cannot_approve',
                );
            }

            // Admin mewajibkan bukti transfer, jadi pesanan tanpa bukti tidak bisa disetujui.
            if ($order->status === 'pending' && $order->paymentMethod?->requires_proof && blank($order->transfer_proof)) {
                throw OrderOperationException::unprocessable(
                    'Pesanan ini belum punya bukti transfer, padahal metode pembayarannya mewajibkan bukti.',
                    'order.transfer_proof_required',
                );
            }

            foreach ($order->unverifiedCheckoutSiblings()->prepend($order) as $approvedOrder) {
                $approvedOrder->fill([
                    'status' => 'processed',
                    'processed_by' => $processedById,
                ]);

                if (empty($approvedOrder->confirmation_date)) {
                    $approvedOrder->confirmation_date = now()->toDateString();
                }

                $approvedOrder->save();
            }

            return $order->refresh();
        });
    }

    /**
     * Admin menolak pesanan yang belum diproses (mis. bukti transfer tidak valid, atau pesanan lunas yang dibatalkan).
     * Selama belum diverifikasi, pesanan dengan satu transfer gabungan ditolak bersama.
     */
    public function rejectByAdmin(Order $order, string $reason, ?int $processedById = null): Order
    {
        $processedById ??= Auth::id();

        return DB::transaction(function () use ($order, $reason, $processedById): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($order->status, ['pending', 'confirmed'], true)) {
                throw OrderOperationException::unprocessable(
                    'Hanya pesanan yang belum diproses yang dapat ditolak.',
                    'order.cannot_reject',
                );
            }

            $orders = $order->unverifiedCheckoutSiblings()->prepend($order);

            // VA yang masih aktif tetap bisa dibayar anggota, jadi pesanannya tidak boleh dibatalkan.
            if ($order->status === 'pending' && $order->hasLiveVirtualAccount()) {
                throw OrderOperationException::unprocessable(
                    'Virtual Account pesanan ini masih aktif. Pesanan batal otomatis bila tidak dibayar sampai kedaluwarsa.',
                    'order.cannot_reject',
                );
            }

            foreach ($orders as $rejectedOrder) {
                $this->inventoryService->restoreForOrder($rejectedOrder);
                $rejectedOrder->processed_by = $processedById;
                $this->orderRepository->cancel($rejectedOrder, $reason);
            }

            return $order->refresh();
        });
    }

    /**
     * Admin mengubah status pesanan pickup (processed → completed/cancelled).
     *
     * @param  array{status: string, notes?: string|null}  $data
     */
    public function updatePickupStatus(Order $order, array $data, ?int $processedById = null): Order
    {
        $processedById ??= Auth::id();
        $newStatus = (string) ($data['status'] ?? '');

        if (! in_array($newStatus, ['completed', 'cancelled'], true)) {
            throw OrderOperationException::unprocessable(
                'Status pickup hanya boleh completed atau cancelled.',
                'order.invalid_pickup_status',
            );
        }

        return DB::transaction(function () use ($order, $data, $processedById, $newStatus): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->delivery_type !== 'pickup' || $order->status !== 'processed') {
                throw OrderOperationException::unprocessable(
                    'Hanya pesanan pickup berstatus Diproses yang dapat diubah statusnya.',
                    'order.cannot_update_pickup_status',
                );
            }

            $updateData = [
                'status' => $newStatus,
                'processed_by' => $processedById,
            ];

            if ($newStatus === 'completed') {
                $updateData['completed_date'] = now()->toDateString();
            }

            if ($newStatus === 'cancelled') {
                $this->inventoryService->restoreForOrder($order);
                $updateData['cancellation_reason'] = $data['notes'] ?? null;
            }

            $order->update($updateData);

            return $order->refresh();
        });
    }

    /**
     * Hitung estimasi ongkir sebelum checkout.
     *
     * @param  array{store_id: int|string, delivery_address_id?: int|string|null, destination_latitude?: float|string|null, destination_longitude?: float|string|null, total_weight?: float|string|null, cart_item_ids?: array<int>|null}  $payload
     * @return array{distance: float, base_fee: float, weight_fee: float, total_fee: float, breakdown: array<string, mixed>}
     */
    public function quoteShipping(User $buyer, array $payload): array
    {
        if (isset($payload['delivery_address_id'])) {
            $deliveryAddress = MemberAddress::query()
                ->where('id', $payload['delivery_address_id'])
                ->ownedBy($buyer)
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

        $totalWeight = $this->resolveTotalWeight($buyer, $payload);

        return (new DeliveryFeeCalculator)->calculateOrFail(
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
    private function resolveTotalWeight(User $buyer, array $payload): float
    {
        if (isset($payload['total_weight'])) {
            return (float) $payload['total_weight'];
        }

        if (! isset($payload['delivery_address_id'])) {
            return 0.0;
        }

        $query = Cart::query()
            ->ownedBy($buyer)
            ->whereRelation('product', 'store_id', (int) $payload['store_id'])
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
