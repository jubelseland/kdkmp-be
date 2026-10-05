<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\OrderOperationException;
use App\Models\Cart;
use App\Models\Member;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Repositories\Contracts\CartRepositoryInterface;
use App\Repositories\Contracts\MemberAddressRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Support\PaymentGatewayApiHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class OrderCheckoutService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly MemberAddressRepositoryInterface $memberAddressRepository,
        private readonly ProductFifoStockService $fifoStockService,
        private readonly OrderInventoryService $inventoryService,
    ) {}

    /**
     * @param  array{
     *     type?: string|null,
     *     delivery_type: string,
     *     delivery_address_id?: int|null,
     *     payment_method_id: int,
     *     order_notes?: string|null,
     *     delivery_fee?: float|int|string|null,
     *     admin_fee?: float|int|string|null,
     *     discount?: float|int|string|null,
     *     prescription_file?: UploadedFile|null,
     *     transfer_proof?: UploadedFile|null
     * }  $data
     * @return array{order: Order, gateway_session: ?PaymentGatewaySession}
     */
    public function checkout(Member $member, array $data): array
    {
        $productType = $data['type'] ?? null;
        $cartItems = $this->cartRepository->getByMember(
            (int) $member->id,
            $productType,
            ['product.store', 'productUnit.tiers'],
        );

        if ($cartItems->isEmpty()) {
            $typeMessage = filled($productType)
                ? "Keranjang {$productType} kosong. Tidak dapat melakukan checkout"
                : 'Keranjang kosong. Tidak dapat melakukan checkout';

            throw OrderOperationException::unprocessable($typeMessage, 'order.cart_empty');
        }

        $deliveryAddress = $this->resolveDeliveryAddress($member, $data);
        $paymentMethod = $this->resolvePaymentMethod($member, (int) $data['payment_method_id']);

        $hasPharmacyProducts = $cartItems->some(function ($item) {
            return $item->product->type === 'pharmacy' && $item->product->requires_prescription;
        });

        $prescriptionFile = $data['prescription_file'] ?? null;
        if ($hasPharmacyProducts && ! ($prescriptionFile instanceof UploadedFile)) {
            throw OrderOperationException::unprocessable(
                'Resep dokter diperlukan untuk produk farmasi yang memerlukan resep',
                'order.prescription_required',
            );
        }

        $order = DB::transaction(function () use ($data, $member, $cartItems, $paymentMethod, $prescriptionFile) {
            [$subtotal, $errors] = $this->validateCartStockAndSubtotal($cartItems, (int) $member->id);

            if ($errors !== []) {
                throw OrderOperationException::unprocessable(
                    'Validasi gagal',
                    'order.checkout_validation_failed',
                    ['items' => $errors],
                );
            }

            $deliveryFee = $this->resolveDeliveryFee($data, $cartItems);
            $adminFee = $data['admin_fee'] ?? 0;
            $discount = $data['discount'] ?? 0;
            $totalAmount = max(0, $subtotal + $deliveryFee + $adminFee - $discount);

            $prescriptionFilePath = $prescriptionFile instanceof UploadedFile
                ? $prescriptionFile->store('prescriptions', 's3')
                : null;

            $transferProof = $data['transfer_proof'] ?? null;
            $transferProofPath = $transferProof instanceof UploadedFile
                ? $transferProof->store('orders/transfer_proof', 's3')
                : null;

            $order = $this->orderRepository->createFromCart([
                'cooperative_id' => $member->cooperative_id,
                'member_id' => $member->id,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'delivery_fee' => $deliveryFee,
                'admin_fee' => $adminFee,
                'total_amount' => $totalAmount,
                'delivery_type' => $data['delivery_type'],
                'delivery_address_id' => $data['delivery_address_id'] ?? null,
                'prescription_file' => $prescriptionFilePath,
                'transfer_proof' => $transferProofPath,
                'status' => 'pending',
                'payment_method_id' => $paymentMethod->id,
                'order_notes' => $data['order_notes'] ?? null,
            ]);

            foreach ($cartItems as $cartItem) {
                $product = Product::query()->whereKey($cartItem->product_id)->lockForUpdate()->firstOrFail();
                $productUnit = $this->resolveOrderProductUnit($product, $cartItem->productUnit);
                $conversionFactor = max(1, (int) ($productUnit?->conversion_factor ?? 1));
                $baseQty = (int) $cartItem->quantity * $conversionFactor;
                $unitPrice = $productUnit
                    ? $productUnit->effectivePrice((int) $cartItem->quantity, (int) $member->id)
                    : $product->effectiveSellingPriceForMember($member->id);
                $itemSubtotal = (int) $cartItem->quantity * $unitPrice;

                $fifoAlloc = $this->fifoStockService->consumeFifoLayers($product, $baseQty);
                $baseUnitCost = (float) $fifoAlloc['weighted_unit_cost'];
                $transactionUnitCost = $baseUnitCost * $conversionFactor;

                OrderDetail::query()->create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_unit_id' => $productUnit?->id,
                    'unit_label' => $productUnit?->label ?? $product->unit,
                    'conversion_factor' => $conversionFactor,
                    'store_id' => $product->store_id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'unit_price' => $unitPrice,
                    'quantity' => $cartItem->quantity,
                    'subtotal' => $itemSubtotal,
                    'cost_price' => $transactionUnitCost,
                ]);

                $product->decrement('stock_quantity', $baseQty);
            }

            $this->cartRepository->softDeleteByIds($cartItems->pluck('id')->map(fn ($id): int => (int) $id)->all());

            return $order;
        });

        $order->load([
            'member',
            'deliveryAddress.village',
            'paymentMethod',
            'orderDetails.product',
            'orderDetails.productUnit',
            'orderDetails.store',
        ]);

        try {
            $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
                $order->paymentMethod,
                $order,
                $member,
                (float) $order->total_amount,
                'Pembayaran order '.$order->order_number,
            );
        } catch (Throwable $e) {
            $this->compensateFailedCheckout($order);

            throw $e;
        }

        return [
            'order' => $order,
            'gateway_session' => $gatewaySession ?? null,
        ];
    }

    public function compensateFailedCheckout(Order $order, string $reason = 'Pembayaran gateway gagal'): void
    {
        DB::transaction(function () use ($order, $reason): void {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $lockedOrder || $lockedOrder->status === 'cancelled') {
                return;
            }

            $this->inventoryService->restoreForOrder($lockedOrder);
            $this->orderRepository->cancel($lockedOrder, $reason);
        });
    }

    /**
     * @param  array{delivery_type: string, delivery_address_id?: int|null}  $data
     */
    private function resolveDeliveryAddress(Member $member, array $data): ?MemberAddress
    {
        if (($data['delivery_type'] ?? null) !== 'delivery') {
            return null;
        }

        $addressId = $data['delivery_address_id'] ?? null;
        if (! $addressId) {
            throw OrderOperationException::unprocessable(
                'Alamat pengiriman wajib diisi untuk pengiriman',
                'order.delivery_address_required',
            );
        }

        $deliveryAddress = $this->memberAddressRepository->findByMember(
            (int) $member->id,
            (int) $addressId,
        );

        if (! $deliveryAddress || ! $deliveryAddress->is_active) {
            throw OrderOperationException::notFound(
                'Alamat pengiriman tidak ditemukan atau tidak aktif',
                'order.delivery_address_not_found',
            );
        }

        return $deliveryAddress;
    }

    private function resolvePaymentMethod(Member $member, int $paymentMethodId): PaymentMethod
    {
        try {
            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod(
                $paymentMethodId,
                (int) $member->cooperative_id,
            );
        } catch (RuntimeException) {
            throw OrderOperationException::notFound(
                'Metode pembayaran tidak ditemukan atau tidak aktif',
                'order.payment_method_not_found',
            );
        }

        return $paymentMethod;
    }

    /**
     * @param  Collection<int, Cart>  $cartItems
     * @return array{0: float|int, 1: list<string>}
     */
    private function validateCartStockAndSubtotal(Collection $cartItems, int $memberId): array
    {
        $subtotal = 0;
        $errors = [];

        foreach ($cartItems as $cartItem) {
            $product = $cartItem->product;

            if (! $product->is_active) {
                $errors[] = "Produk '{$product->name}' tidak aktif lagi";

                continue;
            }

            $conversionFactor = max(1, (int) ($cartItem->productUnit?->conversion_factor ?? 1));
            $requestedBaseQty = (int) $cartItem->quantity * $conversionFactor;

            if ($product->stock_quantity < $requestedBaseQty) {
                $errors[] = "Stok '{$product->name}' tidak mencukupi. Stok tersedia: {$product->stock_quantity}";

                continue;
            }

            $unitPrice = $cartItem->productUnit
                ? $cartItem->productUnit->effectivePrice((int) $cartItem->quantity, $memberId)
                : $product->effectiveSellingPriceForMember($memberId);
            $subtotal += (int) $cartItem->quantity * $unitPrice;
        }

        return [$subtotal, $errors];
    }

    /**
     * @param  array{
     *     delivery_type: string,
     *     delivery_address_id?: int|null,
     *     delivery_fee?: float|int|string|null
     * }  $data
     * @param  Collection<int, Cart>  $cartItems
     */
    private function resolveDeliveryFee(array $data, Collection $cartItems): float|int
    {
        $deliveryFee = $data['delivery_fee'] ?? 0;

        if (! empty($deliveryFee) || ($data['delivery_type'] ?? null) !== 'delivery' || empty($data['delivery_address_id'])) {
            return $deliveryFee;
        }

        try {
            $storeId = $cartItems->first()->product->store_id;
            $deliveryAddress = $this->memberAddressRepository->findByMember(
                (int) $cartItems->first()->member_id,
                (int) $data['delivery_address_id'],
            );

            if ($deliveryAddress && $deliveryAddress->latitude && $deliveryAddress->longitude) {
                $totalWeight = $cartItems->sum(function ($item) {
                    $factor = max(1, (int) ($item->productUnit?->conversion_factor ?? 1));

                    return ($item->product->weight ?? 0) * ((int) $item->quantity * $factor);
                });

                $feeResult = (new DeliveryFeeCalculator)->calculate(
                    $storeId,
                    (float) $deliveryAddress->latitude,
                    (float) $deliveryAddress->longitude,
                    $totalWeight,
                );

                return $feeResult['total_fee'];
            }
        } catch (\Exception $e) {
            Log::warning('Auto-calculate delivery fee failed: '.$e->getMessage());
        }

        return $deliveryFee;
    }

    private function resolveOrderProductUnit(Product $product, ?ProductUnit $cartUnit): ?ProductUnit
    {
        if ($cartUnit && (int) $cartUnit->product_id === (int) $product->id) {
            return ProductUnit::query()
                ->whereKey($cartUnit->id)
                ->where('product_id', $product->id)
                ->where('cooperative_id', $product->cooperative_id)
                ->where('is_active', true)
                ->with('tiers')
                ->first();
        }

        return ProductUnit::query()
            ->where('product_id', $product->id)
            ->where('cooperative_id', $product->cooperative_id)
            ->where('is_active', true)
            ->where('is_default', true)
            ->orderBy('sort_order')
            ->with('tiers')
            ->first() ?? $product->ensureDefaultUnit()->loadMissing('tiers');
    }
}
