<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\CancelOrderRequest;
use App\Http\Requests\Order\CheckoutRequest;
use App\Models\Cart;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Services\DeliveryFeeCalculator;
use App\Services\ProductFifoStockService;
use App\Support\MediaUrl;
use App\Support\PaymentGatewayApiHelper;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class OrderController extends Controller
{
    protected $orderRepository;

    use ApiResponse;

    public function __construct(OrderRepositoryInterface $orderRepository)
    {
        $this->orderRepository = $orderRepository;
    }

    /**
     * Checkout - Create order from cart
     */
    public function checkout(CheckoutRequest $request): JsonResponse
    {
        try {
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');

            // Get cart items using relationship (optimized)
            // Filter by product type if provided (untuk memisahkan checkout sembako dan apotek)
            $cartItems = $member->cartItems()
                ->with(['product.store', 'productUnit.tiers']);

            // Filter by product type jika ada (opsional)
            if ($request->has('type')) {
                $productType = $request->get('type');
                $cartItems->whereHas('product', function ($q) use ($productType) {
                    $q->where('type', $productType);
                });
            }

            $cartItems = $cartItems->get();

            if ($cartItems->isEmpty()) {
                $typeMessage = $request->has('type')
                  ? "Keranjang {$request->type} kosong. Tidak dapat melakukan checkout"
                  : 'Keranjang kosong. Tidak dapat melakukan checkout';

                return $this->errorResponse($typeMessage, 422);
            }

            // Validate delivery address if delivery
            $deliveryAddress = null;
            if ($request->delivery_type === 'delivery') {
                if (! $request->delivery_address_id) {
                    return $this->errorResponse('Alamat pengiriman wajib diisi untuk pengiriman', 422);
                }

                // Use relationship for better query optimization
                $deliveryAddress = $member->addresses()
                    ->where('id', $request->delivery_address_id)
                    ->where('is_active', true)
                    ->first();

                if (! $deliveryAddress) {
                    return $this->notFoundResponse('Alamat pengiriman tidak ditemukan atau tidak aktif');
                }
            }

            // Validate payment method
            $paymentMethod = PaymentMethod::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->find($request->payment_method_id);

            if (! $paymentMethod) {
                return $this->notFoundResponse('Metode pembayaran tidak ditemukan atau tidak aktif');
            }

            // Check if prescription is required for pharmacy products
            $hasPharmacyProducts = $cartItems->some(function ($item) {
                return $item->product->type === 'pharmacy' && $item->product->requires_prescription;
            });

            if ($hasPharmacyProducts && ! $request->hasFile('prescription_file')) {
                return $this->errorResponse('Resep dokter diperlukan untuk produk farmasi yang memerlukan resep', 422);
            }

            DB::beginTransaction();

            // Validate stock and calculate totals
            $subtotal = 0;
            $errors = [];

            foreach ($cartItems as $cartItem) {
                $product = $cartItem->product;

                // Check if product is still active
                if (! $product->is_active) {
                    $errors[] = "Produk '{$product->name}' tidak aktif lagi";

                    continue;
                }

                // Check stock availability
                $conversionFactor = max(1, (int) ($cartItem->productUnit?->conversion_factor ?? 1));
                $requestedBaseQty = (int) $cartItem->quantity * $conversionFactor;

                if ($product->stock_quantity < $requestedBaseQty) {
                    $errors[] = "Stok '{$product->name}' tidak mencukupi. Stok tersedia: {$product->stock_quantity}";

                    continue;
                }

                $unitPrice = $cartItem->productUnit
                    ? $cartItem->productUnit->effectivePrice((int) $cartItem->quantity, (int) $member->id)
                    : $product->effectiveSellingPriceForMember($member->id);
                $itemSubtotal = (int) $cartItem->quantity * $unitPrice;
                $subtotal += $itemSubtotal;
            }

            if (! empty($errors)) {
                DB::rollBack();

                return $this->errorResponse('Validasi gagal', 422, ['items' => $errors]);
            }

            // Calculate fees
            $deliveryFee = $request->delivery_fee ?? 0;

            // Auto-calculate delivery fee jika delivery_type = 'delivery' dan belum di-set manual
            if (empty($deliveryFee) && $request->delivery_type === 'delivery' && $request->delivery_address_id) {
                try {
                    // Ambil store_id dari produk pertama di cart
                    $storeId = $cartItems->first()->product->store_id;

                    // Ambil alamat pengiriman
                    $deliveryAddress = MemberAddress::find($request->delivery_address_id);

                    if ($deliveryAddress && $deliveryAddress->latitude && $deliveryAddress->longitude) {
                        // Hitung total berat dari semua produk di cart
                        $totalWeight = $cartItems->sum(function ($item) {
                            $factor = max(1, (int) ($item->productUnit?->conversion_factor ?? 1));

                            return ($item->product->weight ?? 0) * ((int) $item->quantity * $factor);
                        });

                        // Hitung ongkir menggunakan DeliveryFeeCalculator
                        $feeCalculator = new DeliveryFeeCalculator;
                        $feeResult = $feeCalculator->calculate(
                            $storeId,
                            (float) $deliveryAddress->latitude,
                            (float) $deliveryAddress->longitude,
                            $totalWeight
                        );

                        $deliveryFee = $feeResult['total_fee'];
                    }
                } catch (\Exception $e) {
                    // Jika terjadi error, tetap lanjutkan dengan delivery_fee = 0
                    // Log error untuk debugging
                    Log::warning('Auto-calculate delivery fee failed: '.$e->getMessage());
                }
            }

            $adminFee = $request->admin_fee ?? 0;
            $discount = $request->discount ?? 0;
            $totalAmount = max(0, $subtotal + $deliveryFee + $adminFee - $discount);

            // Handle prescription file upload
            $prescriptionFilePath = null;
            if ($request->hasFile('prescription_file')) {
                $prescriptionFile = $request->file('prescription_file');
                $prescriptionFilePath = $prescriptionFile->store('prescriptions', 's3');
            }

            // Handle transfer proof file upload
            $transferProofPath = null;
            if ($request->hasFile('transfer_proof')) {
                $transferProofFile = $request->file('transfer_proof');
                $transferProofPath = $transferProofFile->store('orders/transfer_proof', 's3');
            }

            // Create order using repository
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
                'payment_method_id' => $request->payment_method_id,
                'order_notes' => $request->order_notes,
            ]);

            // Collect cart item IDs untuk dihapus setelah checkout
            $cartItemIds = $cartItems->pluck('id')->toArray();

            $fifo = app(ProductFifoStockService::class);

            // Create order details and reduce stock (HPP = FIFO)
            foreach ($cartItems as $cartItem) {
                $product = Product::query()->whereKey($cartItem->product_id)->lockForUpdate()->firstOrFail();
                $productUnit = $this->resolveOrderProductUnit($product, $cartItem->productUnit);
                $conversionFactor = max(1, (int) ($productUnit?->conversion_factor ?? 1));
                $baseQty = (int) $cartItem->quantity * $conversionFactor;
                $unitPrice = $productUnit
                    ? $productUnit->effectivePrice((int) $cartItem->quantity, (int) $member->id)
                    : $product->effectiveSellingPriceForMember($member->id);
                $itemSubtotal = (int) $cartItem->quantity * $unitPrice;

                $fifoAlloc = $fifo->consumeFifoLayers($product, $baseQty);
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

            // Clear only checked out cart items (soft delete)
            // Jika ada filter type, hanya hapus cart items dengan type tersebut
            // Jika tidak ada filter, hapus semua cart items (backward compatibility)
            Cart::whereIn('id', $cartItemIds)->delete();

            DB::commit();

            // Load relationships for response
            $order->load([
                'member',
                'deliveryAddress.village',
                'paymentMethod',
                'orderDetails.product',
                'orderDetails.productUnit',
                'orderDetails.store',
            ]);

            // Group by store
            $groupedByStore = $order->orderDetails->groupBy('store_id')->map(function ($details, $storeId) {
                $store = $details->first()->store;
                $storeSubtotal = $details->sum('subtotal');

                return [
                    'store' => [
                        'id' => $store->id,
                        'name' => $store->name,
                        'store_type' => $store->store_type,
                    ],
                    'items' => $details->map(function ($detail) {
                        return [
                            'id' => $detail->id,
                            'product' => [
                                'id' => $detail->product->id,
                                'name' => $detail->product_name,
                                'sku' => $detail->product_sku,
                                'type' => $detail->product->type ?? null, // grocery, pharmacy, general
                            ],
                            'quantity' => $detail->quantity,
                            'product_unit' => [
                                'id' => $detail->product_unit_id,
                                'label' => $detail->unit_label,
                                'conversion_factor' => (int) ($detail->conversion_factor ?? 1),
                            ],
                            'unit_price' => (float) $detail->unit_price,
                            'subtotal' => (float) $detail->subtotal,
                        ];
                    }),
                    'store_subtotal' => (float) $storeSubtotal,
                ];
            })->values();

            $responseData = [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'delivery_type' => $order->delivery_type,
                'subtotal' => (float) $order->subtotal,
                'discount' => (float) $order->discount,
                'delivery_fee' => (float) $order->delivery_fee,
                'admin_fee' => (float) $order->admin_fee,
                'total_amount' => (float) $order->total_amount,
                'delivery_address' => $order->deliveryAddress ? [
                    'id' => $order->deliveryAddress->id,
                    'label' => $order->deliveryAddress->label,
                    'recipient_name' => $order->deliveryAddress->recipient_name,
                    'recipient_phone' => $order->deliveryAddress->recipient_phone,
                    'address' => $order->deliveryAddress->address,
                    'village' => $order->deliveryAddress->village ? $order->deliveryAddress->village->name : null,
                    'postal_code' => $order->deliveryAddress->postal_code,
                ] : null,
                'payment_method' => [
                    'id' => $order->paymentMethod->id,
                    'name' => $order->paymentMethod->name,
                    'type' => $order->paymentMethod->type,
                ],
                'prescription_file' => $order->prescription_file ? MediaUrl::fromKey($order->prescription_file) : null,
                'transfer_proof' => $order->transfer_proof ? MediaUrl::fromKey($order->transfer_proof) : null,
                'order_notes' => $order->order_notes,
                'order_date' => $order->order_date->format('Y-m-d'),
                'stores' => $groupedByStore,
                'created_at' => $order->created_at?->toISOString(),
            ];

            $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
                $order->paymentMethod,
                $order,
                $member,
                (float) $order->total_amount,
                'Pembayaran order '.$order->order_number,
            );

            $paymentPayload = PaymentGatewayApiHelper::paymentPayload($gatewaySession);
            if ($paymentPayload) {
                $responseData['payment'] = $paymentPayload;
            }

            $message = $gatewaySession
                ? 'Pesanan berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
                : 'Pesanan berhasil dibuat';

            return $this->createdResponse($responseData, $message);
        } catch (RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal membuat pesanan', $e);
        }
    }

    /**
     * List orders for authenticated member
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $perPage = $request->get('per_page', 15);

            // Build filters array
            $filters = [];
            if ($request->has('status')) {
                $filters['status'] = $request->get('status');
            }
            if ($request->has('delivery_type')) {
                $filters['delivery_type'] = $request->get('delivery_type');
            }
            if ($request->has('start_date')) {
                $filters['from_date'] = $request->get('start_date');
            }
            if ($request->has('end_date')) {
                $filters['to_date'] = $request->get('end_date');
            }
            if ($request->has('type')) {
                $filters['product_type'] = $request->get('type'); // Filter by product type (grocery, pharmacy, general)
            }

            // Use repository
            $orders = $this->orderRepository->getPaginatedByMember($member->id, $filters, $perPage);

            $formattedOrders = collect($orders->items())->map(function ($order) {
                // Get unique product types in this order
                $productTypes = $order->orderDetails
                    ->map(function ($detail) {
                        return $detail->product->type ?? null;
                    })
                    ->filter()
                    ->unique()
                    ->values()
                    ->toArray();

                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'delivery_type' => $order->delivery_type,
                    'total_amount' => (float) $order->total_amount,
                    'product_types' => $productTypes, // Array of product types: ['grocery'], ['pharmacy'], or ['grocery', 'pharmacy']
                    'tracking_number' => $order->tracking_number, // Nomor resi
                    'courier' => $order->courier ? [
                        'id' => $order->courier->id,
                        'name' => $order->courier->name,
                        'phone' => $order->courier->phone,
                    ] : null,
                    'latest_tracking' => $order->latestDeliveryTracking ? [
                        'status' => $order->latestDeliveryTracking->status,
                        'notes' => $order->latestDeliveryTracking->notes,
                        'latitude' => $order->latestDeliveryTracking->latitude,
                        'longitude' => $order->latestDeliveryTracking->longitude,
                        'photo' => $order->latestDeliveryTracking->photo ? MediaUrl::fromKey($order->latestDeliveryTracking->photo) : null,
                        'updated_at' => $order->latestDeliveryTracking->updated_at?->toISOString(),
                    ] : null,
                    'delivery_address' => $order->deliveryAddress ? [
                        'id' => $order->deliveryAddress->id,
                        'label' => $order->deliveryAddress->label,
                        'address' => $order->deliveryAddress->address,
                        'village' => $order->deliveryAddress->village ? $order->deliveryAddress->village->name : null,
                    ] : null,
                    'payment_method' => $order->paymentMethod ? [
                        'id' => $order->paymentMethod->id,
                        'name' => $order->paymentMethod->name,
                    ] : null,
                    'order_date' => $order->order_date->format('Y-m-d'),
                    'created_at' => $order->created_at?->toISOString(),
                ];
            });

            return $this->successResponse(
                [
                    'orders' => $formattedOrders,
                ],
                'Daftar pesanan berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($orders),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar pesanan', $e);
        }
    }

    /**
     * Get order detail
     */
    public function show(Request $request, string $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            // Use repository
            $order = $this->orderRepository->findByIdAndMember($id, $member->id);

            if (! $order) {
                return $this->notFoundResponse('Pesanan tidak ditemukan');
            }

            // Group by store
            $groupedByStore = $order->orderDetails->groupBy('store_id')->map(function ($details, $storeId) {
                $store = $details->first()->store;
                $storeSubtotal = $details->sum('subtotal');

                return [
                    'store' => [
                        'id' => $store->id,
                        'name' => $store->name,
                        'store_type' => $store->store_type,
                        'logo' => $store->logo ? MediaUrl::fromKey($store->logo) : null,
                    ],
                    'items' => $details->map(function ($detail) {
                        return [
                            'id' => $detail->id,
                            'product' => [
                                'id' => $detail->product->id,
                                'name' => $detail->product_name,
                                'sku' => $detail->product_sku,
                                'type' => $detail->product->type ?? null, // grocery, pharmacy, general
                                'images' => $detail->product->images ? array_map(fn ($image) => MediaUrl::fromKey($image), $detail->product->images) : [],
                            ],
                            'quantity' => $detail->quantity,
                            'product_unit' => [
                                'id' => $detail->product_unit_id,
                                'label' => $detail->unit_label,
                                'conversion_factor' => (int) ($detail->conversion_factor ?? 1),
                            ],
                            'unit_price' => (float) $detail->unit_price,
                            'subtotal' => (float) $detail->subtotal,
                        ];
                    }),
                    'store_subtotal' => (float) $storeSubtotal,
                ];
            })->values();

            // Format delivery tracking history
            $trackingHistory = $order->deliveryTrackings->map(function ($tracking) {
                return [
                    'id' => $tracking->id,
                    'status' => $tracking->status,
                    'notes' => $tracking->notes,
                    'latitude' => $tracking->latitude,
                    'longitude' => $tracking->longitude,
                    'photo' => $tracking->photo ? MediaUrl::fromKey($tracking->photo) : null,
                    'created_at' => $tracking->created_at?->toISOString(),
                    'updated_at' => $tracking->updated_at?->toISOString(),
                ];
            })->sortBy('created_at')->values();

            $responseData = [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'delivery_type' => $order->delivery_type,
                'subtotal' => (float) $order->subtotal,
                'discount' => (float) $order->discount,
                'delivery_fee' => (float) $order->delivery_fee,
                'admin_fee' => (float) $order->admin_fee,
                'total_amount' => (float) $order->total_amount,
                'tracking_number' => $order->tracking_number, // Nomor resi
                'courier' => $order->courier ? [
                    'id' => $order->courier->id,
                    'name' => $order->courier->name,
                    'phone' => $order->courier->phone,
                ] : null,
                'courier_assigned_at' => $order->courier_assigned_at?->toISOString(),
                'courier_notes' => $order->courier_notes,
                'latest_tracking' => $order->latestDeliveryTracking ? [
                    'status' => $order->latestDeliveryTracking->status,
                    'notes' => $order->latestDeliveryTracking->notes,
                    'latitude' => $order->latestDeliveryTracking->latitude,
                    'longitude' => $order->latestDeliveryTracking->longitude,
                    'photo' => $order->latestDeliveryTracking->photo ? MediaUrl::fromKey($order->latestDeliveryTracking->photo) : null,
                    'updated_at' => $order->latestDeliveryTracking->updated_at?->toISOString(),
                ] : null,
                'tracking_history' => $trackingHistory, // History lengkap tracking
                'delivery_address' => $order->deliveryAddress ? [
                    'id' => $order->deliveryAddress->id,
                    'label' => $order->deliveryAddress->label,
                    'recipient_name' => $order->deliveryAddress->recipient_name,
                    'recipient_phone' => $order->deliveryAddress->recipient_phone,
                    'address' => $order->deliveryAddress->address,
                    'village' => $order->deliveryAddress->village ? $order->deliveryAddress->village->name : null,
                    'postal_code' => $order->deliveryAddress->postal_code,
                ] : null,
                'payment_method' => $order->paymentMethod ? [
                    'id' => $order->paymentMethod->id,
                    'name' => $order->paymentMethod->name,
                    'type' => $order->paymentMethod->type,
                ] : null,
                'prescription_file' => $order->prescription_file ? MediaUrl::fromKey($order->prescription_file) : null,
                'transfer_proof' => $order->transfer_proof ? MediaUrl::fromKey($order->transfer_proof) : null,
                'order_notes' => $order->order_notes,
                'cancellation_reason' => $order->cancellation_reason,
                'order_date' => $order->order_date->format('Y-m-d'),
                'confirmation_date' => $order->confirmation_date ? $order->confirmation_date->format('Y-m-d') : null,
                'delivery_date' => $order->delivery_date ? $order->delivery_date->format('Y-m-d') : null,
                'completed_date' => $order->completed_date ? $order->completed_date->format('Y-m-d') : null,
                'stores' => $groupedByStore,
                'created_at' => $order->created_at?->toISOString(),
                'updated_at' => $order->updated_at?->toISOString(),
            ];

            return $this->successResponse($responseData, 'Detail pesanan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail pesanan', $e);
        }
    }

    /**
     * Cancel order
     */
    public function cancel(CancelOrderRequest $request, string $id): JsonResponse
    {
        try {
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');

            $order = Order::where('member_id', $member->id)
                ->find($id);

            if (! $order) {
                return $this->notFoundResponse('Pesanan tidak ditemukan');
            }

            // Only allow cancellation for pending or confirmed orders
            if (! in_array($order->status, ['pending', 'confirmed'])) {
                return $this->errorResponse('Pesanan tidak dapat dibatalkan karena sudah diproses', 422);
            }

            DB::beginTransaction();

            $fifo = app(ProductFifoStockService::class);

            // Restore stock + lapisan FIFO (bila ada cost tersimpan)
            foreach ($order->orderDetails as $detail) {
                $product = Product::query()->whereKey($detail->product_id)->lockForUpdate()->first();
                if (! $product) {
                    continue;
                }

                $restoreBaseQty = (int) $detail->quantity * max(1, (int) ($detail->conversion_factor ?? 1));
                $product->increment('stock_quantity', $restoreBaseQty);
                $costPerTransactionUnit = (float) ($detail->cost_price ?? $product->purchase_price ?? 0);
                $factor = max(1, (int) ($detail->conversion_factor ?? 1));
                $fifo->restoreAfterSale($product, $restoreBaseQty, $costPerTransactionUnit / $factor);
            }

            // Update order status using repository
            $this->orderRepository->cancel($order, $request->cancellation_reason ?? 'Dibatalkan oleh anggota');

            DB::commit();

            return $this->successResponse([
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => 'cancelled',
                'cancellation_reason' => $request->cancellation_reason ?? 'Dibatalkan oleh anggota',
            ], 'Pesanan berhasil dibatalkan');
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal membatalkan pesanan', $e);
        }
    }

    /**
     * Confirm delivery (mark as completed by member)
     */
    public function confirmDelivery(Request $request, string $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $order = Order::where('member_id', $member->id)
                ->find($id);

            if (! $order) {
                return $this->notFoundResponse('Pesanan tidak ditemukan');
            }

            // Allow confirmation for both 'on_delivery' and 'delivered' statuses
            if (! in_array($order->status, ['on_delivery', 'delivered'])) {
                return $this->errorResponse('Pesanan hanya dapat dikonfirmasi saat status on_delivery atau delivered', 422);
            }

            // Use repository to confirm delivery
            $this->orderRepository->confirmDelivery($order);

            return $this->successResponse([
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => 'completed',
                'completed_date' => now()->format('Y-m-d'),
            ], 'Pesanan telah berhasil dikonfirmasi sebagai selesai oleh anggota');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengonfirmasi pesanan', $e);
        }
    }

    /**
     * Calculate shipping fee (preview ongkir sebelum checkout)
     */
    public function calculateShipping(Request $request): JsonResponse
    {
        try {
            // Validasi input - support 2 mode: delivery_address_id OR direct coordinates
            $request->validate([
                'store_id' => 'required|integer|exists:stores,id',
                'delivery_address_id' => 'required_without_all:destination_latitude,destination_longitude|integer|exists:member_addresses,id',
                'destination_latitude' => 'required_without:delivery_address_id|numeric|between:-90,90',
                'destination_longitude' => 'required_without:delivery_address_id|numeric|between:-180,180',
                'total_weight' => 'nullable|numeric|min:0',
                'cart_item_ids' => 'nullable|array',
                'cart_item_ids.*' => 'integer|exists:carts,id',
            ]);

            $member = $request->attributes->get('member');

            // Determine destination coordinates
            $destinationLat = null;
            $destinationLon = null;

            if ($request->has('delivery_address_id')) {
                // Mode 1: Using delivery_address_id (requires member)
                // Ambil alamat pengiriman
                $deliveryAddress = MemberAddress::where('id', $request->delivery_address_id)
                    ->where('member_id', $member->id)
                    ->first();

                if (! $deliveryAddress) {
                    return $this->notFoundResponse('Alamat pengiriman tidak ditemukan');
                }

                // Validasi koordinat alamat
                if (empty($deliveryAddress->latitude) || empty($deliveryAddress->longitude)) {
                    return $this->errorResponse('Koordinat alamat pengiriman belum diatur. Silakan update alamat dengan koordinat GPS.', 422);
                }

                $destinationLat = (float) $deliveryAddress->latitude;
                $destinationLon = (float) $deliveryAddress->longitude;
            } else {
                // Mode 2: Using direct coordinates (for testing/preview)
                $destinationLat = (float) $request->destination_latitude;
                $destinationLon = (float) $request->destination_longitude;
            }

            // Hitung total berat
            $totalWeight = 0;

            if ($request->has('total_weight')) {
                // Mode: Direct weight input (for preview/testing)
                $totalWeight = (float) $request->total_weight;
            } elseif ($request->has('delivery_address_id')) {
                // Mode: Calculate from cart (requires member)
                if ($request->has('cart_item_ids') && ! empty($request->cart_item_ids)) {
                    // Hitung dari cart items yang dipilih
                    $cartItems = Cart::whereIn('id', $request->cart_item_ids)
                        ->where('member_id', $member->id)
                        ->with(['product', 'productUnit'])
                        ->get();

                    $totalWeight = $cartItems->sum(function ($item) {
                        $factor = max(1, (int) ($item->productUnit?->conversion_factor ?? 1));

                        return ($item->product->weight ?? 0) * ((int) $item->quantity * $factor);
                    });
                } else {
                    // Hitung dari semua cart items member
                    $cartItems = Cart::where('member_id', $member->id)
                        ->with(['product', 'productUnit'])
                        ->get();

                    $totalWeight = $cartItems->sum(function ($item) {
                        $factor = max(1, (int) ($item->productUnit?->conversion_factor ?? 1));

                        return ($item->product->weight ?? 0) * ((int) $item->quantity * $factor);
                    });
                }
            }

            // Hitung ongkir
            $feeCalculator = new DeliveryFeeCalculator;
            $feeResult = $feeCalculator->calculate(
                $request->store_id,
                $destinationLat,
                $destinationLon,
                $totalWeight
            );

            return $this->successResponse([
                'distance' => $feeResult['distance'],
                'base_fee' => $feeResult['base_fee'],
                'weight_fee' => $feeResult['weight_fee'],
                'total_fee' => $feeResult['total_fee'],
                'breakdown' => $feeResult['breakdown'],
                'formatted' => [
                    'distance' => number_format($feeResult['distance'], 2, ',', '.').' km',
                    'base_fee' => 'Rp '.number_format($feeResult['base_fee'], 0, ',', '.'),
                    'weight_fee' => 'Rp '.number_format($feeResult['weight_fee'], 0, ',', '.'),
                    'total_fee' => 'Rp '.number_format($feeResult['total_fee'], 0, ',', '.'),
                ],
            ], 'Perhitungan ongkir berhasil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghitung ongkir', $e);
        }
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
