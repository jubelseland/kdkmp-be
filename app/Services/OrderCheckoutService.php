<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\OrderOperationException;
use App\Http\Requests\Order\CheckoutRequest;
use App\Models\Cart;
use App\Models\Member;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Support\PaymentGatewayApiHelper;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class OrderCheckoutService
{
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ProductFifoStockService $fifoStockService,
    ) {}

    /**
     * @return array{order: Order, gateway_session: ?PaymentGatewaySession}
     */
    public function checkout(CheckoutRequest $request, Member $member): array
    {
        $cartItems = $this->loadCartItems($member, $request->input('type'));

        if ($cartItems->isEmpty()) {
            $typeMessage = $request->filled('type')
                ? "Keranjang {$request->type} kosong. Tidak dapat melakukan checkout"
                : 'Keranjang kosong. Tidak dapat melakukan checkout';

            throw OrderOperationException::unprocessable($typeMessage, 'order.cart_empty');
        }

        $deliveryAddress = $this->resolveDeliveryAddress($request, $member);
        $paymentMethod = $this->resolvePaymentMethod($request, $member);

        $hasPharmacyProducts = $cartItems->some(function ($item) {
            return $item->product->type === 'pharmacy' && $item->product->requires_prescription;
        });

        if ($hasPharmacyProducts && ! $request->hasFile('prescription_file')) {
            throw OrderOperationException::unprocessable(
                'Resep dokter diperlukan untuk produk farmasi yang memerlukan resep',
                'order.prescription_required',
            );
        }

        $order = DB::transaction(function () use ($request, $member, $cartItems, $paymentMethod) {
            [$subtotal, $errors] = $this->validateCartStockAndSubtotal($cartItems, (int) $member->id);

            if ($errors !== []) {
                throw OrderOperationException::unprocessable(
                    'Validasi gagal',
                    'order.checkout_validation_failed',
                    ['items' => $errors],
                );
            }

            $deliveryFee = $this->resolveDeliveryFee($request, $cartItems);
            $adminFee = $request->admin_fee ?? 0;
            $discount = $request->discount ?? 0;
            $totalAmount = max(0, $subtotal + $deliveryFee + $adminFee - $discount);

            $prescriptionFilePath = $request->hasFile('prescription_file')
                ? $request->file('prescription_file')->store('prescriptions', 's3')
                : null;

            $transferProofPath = $request->hasFile('transfer_proof')
                ? $request->file('transfer_proof')->store('orders/transfer_proof', 's3')
                : null;

            $order = $this->orderRepository->createFromCart([
                'cooperative_id' => $member->cooperative_id,
                'member_id' => $member->id,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'delivery_fee' => $deliveryFee,
                'admin_fee' => $adminFee,
                'total_amount' => $totalAmount,
                'delivery_type' => $request->delivery_type,
                'delivery_address_id' => $request->delivery_address_id ?? null,
                'prescription_file' => $prescriptionFilePath,
                'transfer_proof' => $transferProofPath,
                'status' => 'pending',
                'payment_method_id' => $paymentMethod->id,
                'order_notes' => $request->order_notes,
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

                OrderDetail::create([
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

            Cart::whereIn('id', $cartItems->pluck('id')->all())->delete();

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

    public function compensateFailedCheckout(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $lockedOrder || $lockedOrder->status === 'cancelled') {
                return;
            }

            foreach ($lockedOrder->orderDetails as $detail) {
                $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();

                if (! $product) {
                    continue;
                }

                $restoreBaseQty = (int) $detail->quantity * max(1, (int) ($detail->conversion_factor ?? 1));
                $product->increment('stock_quantity', $restoreBaseQty);
                $costPerTransactionUnit = (float) ($detail->cost_price ?? $product->purchase_price ?? 0);
                $factor = max(1, (int) ($detail->conversion_factor ?? 1));
                $this->fifoStockService->restoreAfterSale($product, $restoreBaseQty, $costPerTransactionUnit / $factor);
            }

            $this->orderRepository->cancel($lockedOrder, 'Pembayaran gateway gagal');
        });
    }

    /**
     * @return Collection<int, Cart>
     */
    private function loadCartItems(Member $member, mixed $productType): Collection
    {
        $cartItems = $member->cartItems()
            ->with(['product.store', 'productUnit.tiers']);

        if ($productType) {
            $cartItems->whereHas('product', function ($q) use ($productType) {
                $q->where('type', $productType);
            });
        }

        return $cartItems->get();
    }

    private function resolveDeliveryAddress(CheckoutRequest $request, Member $member): ?MemberAddress
    {
        if ($request->delivery_type !== 'delivery') {
            return null;
        }

        if (! $request->delivery_address_id) {
            throw OrderOperationException::unprocessable(
                'Alamat pengiriman wajib diisi untuk pengiriman',
                'order.delivery_address_required',
            );
        }

        $deliveryAddress = $member->addresses()
            ->where('id', $request->delivery_address_id)
            ->where('is_active', true)
            ->first();

        if (! $deliveryAddress) {
            throw OrderOperationException::notFound(
                'Alamat pengiriman tidak ditemukan atau tidak aktif',
                'order.delivery_address_not_found',
            );
        }

        return $deliveryAddress;
    }

    private function resolvePaymentMethod(CheckoutRequest $request, Member $member): PaymentMethod
    {
        $paymentMethod = PaymentMethod::query()
            ->where('cooperative_id', $member->cooperative_id)
            ->where('is_active', true)
            ->find($request->payment_method_id);

        if (! $paymentMethod) {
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
     * @param  Collection<int, Cart>  $cartItems
     */
    private function resolveDeliveryFee(CheckoutRequest $request, Collection $cartItems): float|int
    {
        $deliveryFee = $request->delivery_fee ?? 0;

        if (! empty($deliveryFee) || $request->delivery_type !== 'delivery' || ! $request->delivery_address_id) {
            return $deliveryFee;
        }

        try {
            $storeId = $cartItems->first()->product->store_id;
            $deliveryAddress = MemberAddress::find($request->delivery_address_id);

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
