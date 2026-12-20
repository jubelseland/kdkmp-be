<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\OrderOperationException;
use App\Exceptions\PaymentPinException;
use App\Exceptions\SavingOperationException;
use App\Models\Cart;
use App\Models\Member;
use App\Models\MemberAddress;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\User;
use App\Repositories\Contracts\CartRepositoryInterface;
use App\Repositories\Contracts\MemberAddressRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Services\Settlement\OrderPaymentSettlementService;
use App\Support\PaymentGatewayApiHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        private readonly SavingBalancePaymentService $savingPayments,
        private readonly SavingBalanceUsageService $savingUsage,
        private readonly MemberPaymentPinService $paymentPins,
    ) {}

    /**
     * @param  array{
     *     type?: string|null,
     *     delivery_type: string,
     *     delivery_address_id?: int|null,
     *     payment_method_id: int,
     *     payment_pin?: string|null,
     *     saving_account_id?: int|null,
     *     order_notes?: string|null,
     *     prescription_file?: UploadedFile|null,
     *     transfer_proof?: UploadedFile|null
     * }  $data
     * Satu checkout menghasilkan satu pesanan per toko; semuanya berbagi `checkout_group`.
     * @return array{order: Order, orders: Collection<int, Order>, gateway_session: ?PaymentGatewaySession}
     */
    public function checkout(User $buyer, array $data): array
    {
        // Hanya anggota aktif yang tercatat sebagai anggota; selainnya pelanggan umum.
        $member = $buyer->buyingMember();
        $memberId = $member?->id;
        $cooperativeId = (int) $buyer->shoppingCooperativeId();

        $productType = $data['type'] ?? null;
        $cartItems = $this->cartRepository->getByBuyer(
            $buyer,
            $productType,
            ['product.store', 'productUnit.tiers'],
        );

        if ($cartItems->isEmpty()) {
            $typeMessage = filled($productType)
                ? "Keranjang {$productType} kosong. Tidak dapat melakukan checkout"
                : 'Keranjang kosong. Tidak dapat melakukan checkout';

            throw OrderOperationException::unprocessable($typeMessage, 'order.cart_empty');
        }

        $deliveryAddress = $this->resolveDeliveryAddress($buyer, $data);
        $paymentMethod = $this->resolvePaymentMethod($cooperativeId, (int) $data['payment_method_id']);

        // Admin mewajibkan bukti transfer: tanpa berkas, checkout ditolak sebelum stok dipotong.
        if ($paymentMethod->requires_proof && ! (($data['transfer_proof'] ?? null) instanceof UploadedFile)) {
            throw OrderOperationException::unprocessable(
                'Bukti transfer wajib diunggah untuk metode pembayaran ini',
                'order.transfer_proof_required',
            );
        }

        $paysWithSavingBalance = $paymentMethod->isSavingBalance();

        if ($paysWithSavingBalance && ! $member) {
            throw OrderOperationException::unprocessable(
                'Pembayaran dengan saldo simpanan hanya untuk anggota koperasi.',
                'order.saving_balance_member_only',
            );
        }

        if ($paysWithSavingBalance && blank($data['payment_pin'] ?? null)) {
            throw PaymentPinException::required();
        }

        $itemsByStore = $cartItems->groupBy(fn (Cart $item): int => (int) $item->product->store_id)->sortKeys();

        $hasPharmacyProducts = $cartItems->some(fn (Cart $item): bool => $this->needsPrescription($item));

        $prescriptionFile = $data['prescription_file'] ?? null;
        if ($hasPharmacyProducts && ! ($prescriptionFile instanceof UploadedFile)) {
            throw OrderOperationException::unprocessable(
                'Resep dokter diperlukan untuk produk farmasi yang memerlukan resep',
                'order.prescription_required',
            );
        }

        // PIN diperiksa di luar transaksi pesanan: percobaan salah harus tetap tercatat walau pesanan gagal dibuat.
        if ($paysWithSavingBalance) {
            $this->paymentPins->verify($member, (string) $data['payment_pin']);
        }

        $orders = DB::transaction(function () use ($data, $buyer, $member, $memberId, $cooperativeId, $cartItems, $itemsByStore, $deliveryAddress, $paymentMethod, $prescriptionFile, $paysWithSavingBalance): Collection {
            [, $errors] = $this->validateCartStockAndSubtotal($cartItems, $memberId);

            if ($errors !== []) {
                throw OrderOperationException::unprocessable(
                    'Validasi gagal',
                    'order.checkout_validation_failed',
                    ['items' => $errors],
                );
            }

            $prescriptionFilePath = $prescriptionFile instanceof UploadedFile
                ? $prescriptionFile->store('prescriptions', 's3')
                : null;

            $transferProof = $data['transfer_proof'] ?? null;
            $transferProofPath = $transferProof instanceof UploadedFile
                ? $transferProof->store('orders/transfer_proof', 's3')
                : null;

            $checkoutGroup = (string) Str::ulid();

            $orders = $itemsByStore->values()->map(function (Collection $storeItems) use (
                $data, $buyer, $memberId, $cooperativeId, $deliveryAddress, $paymentMethod, $prescriptionFilePath, $transferProofPath, $checkoutGroup
            ): Order {
                [$subtotal] = $this->validateCartStockAndSubtotal($storeItems, $memberId);

                // Biaya selalu ditentukan server; belum ada aturan biaya admin maupun diskon untuk pesanan online.
                $deliveryFee = $this->resolveDeliveryFee($deliveryAddress, $storeItems);

                $order = $this->orderRepository->createFromCart([
                    'cooperative_id' => $cooperativeId,
                    'member_id' => $memberId,
                    'user_id' => $buyer->id,
                    'checkout_group' => $checkoutGroup,
                    'subtotal' => $subtotal,
                    'discount' => 0,
                    'delivery_fee' => $deliveryFee,
                    'admin_fee' => 0,
                    'total_amount' => $subtotal + $deliveryFee,
                    'delivery_type' => $data['delivery_type'],
                    'delivery_address_id' => $deliveryAddress?->id,
                    'prescription_file' => $storeItems->contains(fn (Cart $item): bool => $this->needsPrescription($item))
                        ? $prescriptionFilePath
                        : null,
                    'transfer_proof' => $transferProofPath,
                    'status' => 'pending',
                    'payment_method_id' => $paymentMethod->id,
                    'order_notes' => $data['order_notes'] ?? null,
                ]);

                $this->createOrderDetails($order, $storeItems, $memberId);

                return $order;
            });

            // Dalam transaksi yang sama dengan pembuatan pesanan: stok kurang atau saldo kurang membatalkan keduanya.
            if ($paysWithSavingBalance) {
                $this->paySavingBalance($member, $orders, $paymentMethod, isset($data['saving_account_id']) ? (int) $data['saving_account_id'] : null);
            }

            $this->cartRepository->softDeleteByIds($cartItems->pluck('id')->map(fn ($id): int => (int) $id)->all());

            return $orders;
        });

        $orders->each(fn (Order $order) => $order->load([
            'member',
            'user',
            'deliveryAddress.village',
            'paymentMethod',
            'orderDetails.product',
            'orderDetails.productUnit',
            'orderDetails.store',
        ]));

        $order = $orders->first();

        try {
            // Satu VA untuk total seluruh pesanan; pesanan lain dicatat sebagai sibling pada sesi.
            $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
                $order->paymentMethod,
                $order,
                $member ?? $buyer,
                (float) $orders->sum('total_amount'),
                'Pembayaran order '.$orders->pluck('order_number')->implode(', '),
            );

            // Penyedia VA menolak: sesi berstatus gagal tanpa nomor VA. Checkout dianggap gagal agar pembeli
            // tidak menerima pesanan yang tidak bisa dibayar sementara stoknya terkunci.
            if ($gatewaySession && ! $gatewaySession->isPending()) {
                throw OrderOperationException::unprocessable(
                    'Virtual Account gagal dibuat. Pesanan dibatalkan dan keranjang dikembalikan, silakan coba lagi.',
                    'order.payment_gateway_failed',
                );
            }

            if ($gatewaySession && $orders->count() > 1) {
                $gatewaySession->update([
                    'request_payload' => array_merge($gatewaySession->request_payload ?? [], [
                        'sibling_payable_ids' => $orders->skip(1)->pluck('id')->values()->all(),
                    ]),
                ]);
            }
        } catch (Throwable $e) {
            $orders->each(fn (Order $createdOrder) => $this->compensateFailedCheckout($createdOrder));
            $this->cartRepository->restoreByIds($cartItems->pluck('id')->map(fn ($id): int => (int) $id)->all());

            throw $e;
        }

        return [
            'order' => $order,
            'orders' => $orders,
            'gateway_session' => $gatewaySession,
        ];
    }

    /**
     * Potong satu rekening simpanan untuk seluruh pesanan checkout ini, lalu tandai pesanan sudah dibayar.
     *
     * @param  Collection<int, Order>  $orders
     *
     * @throws SavingOperationException
     */
    private function paySavingBalance(Member $member, Collection $orders, PaymentMethod $method, ?int $requestedAccountId): void
    {
        $total = round((float) $orders->sum('total_amount'), 2);
        $accounts = $this->savingUsage->usableAccounts($member, $method);

        if ($accounts->isEmpty()) {
            throw SavingOperationException::unprocessable('Anda belum punya simpanan yang bisa dipakai untuk membayar.', 'saving_balance.no_usable_account');
        }

        if ($requestedAccountId !== null) {
            $account = $accounts->firstWhere('id', $requestedAccountId);

            if (! $account) {
                throw SavingOperationException::unprocessable('Rekening simpanan ini tidak bisa dipakai untuk membayar.', 'saving_balance.account_not_allowed');
            }
        } else {
            $candidates = $accounts->filter(fn ($candidate): bool => (float) $candidate->usable_amount >= $total)->values();

            if ($candidates->count() > 1) {
                throw SavingOperationException::unprocessable('Pilih rekening simpanan yang akan dipakai membayar.', 'saving_balance.account_required');
            }

            $account = $candidates->first() ?? $accounts->sortByDesc('usable_amount')->first();
        }

        if ((float) $account->usable_amount < $total) {
            throw SavingOperationException::unprocessable(
                sprintf('Saldo simpanan yang bisa dipakai Rp %s tidak cukup untuk membayar Rp %s.', number_format((float) $account->usable_amount, 0, ',', '.'), number_format($total, 0, ',', '.')),
                'saving_balance.insufficient',
            );
        }

        foreach ($orders as $order) {
            $this->savingPayments->pay($member, $order, $method, (int) $account->id, (float) $order->total_amount, "Pembayaran pesanan {$order->order_number}");

            app(OrderPaymentSettlementService::class)->confirmPayment($order);
        }
    }

    private function needsPrescription(Cart $item): bool
    {
        return $item->product->type === 'pharmacy' && (bool) $item->product->requires_prescription;
    }

    /**
     * @param  Collection<int, Cart>  $cartItems
     */
    private function createOrderDetails(Order $order, Collection $cartItems, ?int $memberId): void
    {
        foreach ($cartItems as $cartItem) {
            $product = Product::query()->whereKey($cartItem->product_id)->lockForUpdate()->firstOrFail();
            $productUnit = $this->resolveOrderProductUnit($product, $cartItem->productUnit);
            $conversionFactor = max(1, (int) ($productUnit?->conversion_factor ?? 1));
            $baseQty = (int) $cartItem->quantity * $conversionFactor;
            $unitPrice = $productUnit
                ? $productUnit->effectivePrice((int) $cartItem->quantity, $memberId)
                : $product->effectiveSellingPriceForMember($memberId);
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
    private function resolveDeliveryAddress(User $buyer, array $data): ?MemberAddress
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

        $deliveryAddress = $this->memberAddressRepository->findByBuyer(
            $buyer,
            (int) $addressId,
        );

        if (! $deliveryAddress || ! $deliveryAddress->is_active) {
            throw OrderOperationException::notFound(
                'Alamat pengiriman tidak ditemukan atau tidak aktif',
                'order.delivery_address_not_found',
            );
        }

        if (empty($deliveryAddress->latitude) || empty($deliveryAddress->longitude)) {
            throw OrderOperationException::unprocessable(
                'Koordinat alamat pengiriman belum diatur. Silakan update alamat dengan koordinat GPS.',
                'order.address_coordinates_missing',
            );
        }

        return $deliveryAddress;
    }

    private function resolvePaymentMethod(int $cooperativeId, int $paymentMethodId): PaymentMethod
    {
        // Saldo simpanan bukan metode umum (PaymentGatewayApiHelper menolaknya); marketplace memakainya lewat jalur sendiri.
        $savingBalance = PaymentMethod::query()
            ->whereKey($paymentMethodId)
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->where('type', PaymentMethod::TYPE_SAVING_BALANCE)
            ->whereNotNull('saving_balance_scope')
            ->first();

        if ($savingBalance) {
            $allowed = $savingBalance->allowed_transaction_types ?? [];

            if ($allowed !== [] && ! in_array('marketplace', $allowed, true)) {
                throw OrderOperationException::notFound(
                    'Metode pembayaran tidak ditemukan atau tidak aktif',
                    'order.payment_method_not_found',
                );
            }

            return $savingBalance;
        }

        try {
            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod(
                $paymentMethodId,
                $cooperativeId,
                'marketplace',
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
    private function validateCartStockAndSubtotal(Collection $cartItems, ?int $memberId): array
    {
        $subtotal = 0;
        $errors = [];

        // Produk yang sama dengan satuan berbeda (1 pcs + 1 karton) berbagi satu stok, jadi dicek dari totalnya.
        $baseQtyPerProduct = $cartItems
            ->groupBy('product_id')
            ->map(fn (Collection $items): int => (int) $items->sum(
                fn (Cart $item): int => (int) $item->quantity * max(1, (int) ($item->productUnit?->conversion_factor ?? 1)),
            ));
        $reportedProducts = [];

        foreach ($cartItems as $cartItem) {
            $product = $cartItem->product;

            if (! $product->is_active) {
                $errors[] = "Produk '{$product->name}' tidak aktif lagi";

                continue;
            }

            $conversionFactor = max(1, (int) ($cartItem->productUnit?->conversion_factor ?? 1));
            $requestedBaseQty = (int) $cartItem->quantity * $conversionFactor;

            if ($product->stock_quantity < max($requestedBaseQty, (int) ($baseQtyPerProduct[$cartItem->product_id] ?? 0))) {
                if (! isset($reportedProducts[$product->id])) {
                    $errors[] = "Stok '{$product->name}' tidak mencukupi. Stok tersedia: {$product->stock_quantity}";
                    $reportedProducts[$product->id] = true;
                }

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
    private function resolveDeliveryFee(?MemberAddress $deliveryAddress, Collection $cartItems): float
    {
        if (! $deliveryAddress) {
            return 0.0;
        }

        $totalWeight = $cartItems->sum(function ($item) {
            $factor = max(1, (int) ($item->productUnit?->conversion_factor ?? 1));

            return ($item->product->weight ?? 0) * ((int) $item->quantity * $factor);
        });

        $feeResult = (new DeliveryFeeCalculator)->calculateOrFail(
            (int) $cartItems->first()->product->store_id,
            (float) $deliveryAddress->latitude,
            (float) $deliveryAddress->longitude,
            (float) $totalWeight,
        );

        return (float) $feeResult['total_fee'];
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
