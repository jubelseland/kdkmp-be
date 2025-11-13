<?php

namespace App\Http\Controllers\Api\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\CheckoutRequest;
use App\Http\Requests\Order\CancelOrderRequest;
use App\Http\Resources\Order\OrderResource;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\MemberAddress;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OrderController extends Controller
{
  protected $orderRepository;

  public function __construct(OrderRepositoryInterface $orderRepository)
  {
    $this->orderRepository = $orderRepository;
  }
  /**
   * Checkout - Create order from cart
   *
   * @param CheckoutRequest $request
   * @return JsonResponse
   */
  public function checkout(CheckoutRequest $request): JsonResponse
  {
    try {
      // Member is injected by EnsureMemberExists middleware
      $member = $request->attributes->get('member');
      $user = Auth::user();

      // Get cart items using relationship (optimized)
      $cartItems = $member->cartItems()
        ->with(['product.store'])
        ->get();

      if ($cartItems->isEmpty()) {
        return response()->json([
          'success' => false,
          'message' => 'Keranjang kosong. Tidak dapat melakukan checkout',
        ], 422);
      }

      // Validate product type consistency - prevent mixed category checkout
      $productTypes = $cartItems->pluck('product.type')->unique();
      if ($productTypes->count() > 1) {
        return response()->json([
          'success' => false,
          'message' => 'Checkout gagal. Keranjang mengandung campuran produk dari kategori berbeda. Silakan pisahkan transaksi sembako dan apotek.',
        ], 422);
      }

      // Validate delivery address if delivery
      $deliveryAddress = null;
      if ($request->delivery_type === 'delivery') {
        if (!$request->delivery_address_id) {
          return response()->json([
            'success' => false,
            'message' => 'Alamat pengiriman wajib diisi untuk pengiriman',
          ], 422);
        }

        // Use relationship for better query optimization
        $deliveryAddress = $member->memberAddresses()
          ->where('id', $request->delivery_address_id)
          ->where('is_active', true)
          ->first();

        if (!$deliveryAddress) {
          return response()->json([
            'success' => false,
            'message' => 'Alamat pengiriman tidak ditemukan atau tidak aktif',
          ], 404);
        }
      }

      // Validate payment method
      $paymentMethod = PaymentMethod::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->find($request->payment_method_id);

      if (!$paymentMethod) {
        return response()->json([
          'success' => false,
          'message' => 'Metode pembayaran tidak ditemukan atau tidak aktif',
        ], 404);
      }

      // Check if prescription is required for pharmacy products
      $hasPharmacyProducts = $cartItems->some(function ($item) {
        return $item->product->type === 'pharmacy' && $item->product->requires_prescription;
      });

      if ($hasPharmacyProducts && !$request->hasFile('prescription_file')) {
        return response()->json([
          'success' => false,
          'message' => 'Resep dokter diperlukan untuk produk farmasi yang memerlukan resep',
        ], 422);
      }

      DB::beginTransaction();

      // Validate stock and calculate totals
      $subtotal = 0;
      $errors = [];

      foreach ($cartItems as $cartItem) {
        $product = $cartItem->product;

        // Check if product is still active
        if (!$product->is_active) {
          $errors[] = "Produk '{$product->name}' tidak aktif lagi";
          continue;
        }

        // Check stock availability
        if ($product->stock_quantity < $cartItem->quantity) {
          $errors[] = "Stok '{$product->name}' tidak mencukupi. Stok tersedia: {$product->stock_quantity}";
          continue;
        }

        $itemSubtotal = $cartItem->quantity * $product->selling_price;
        $subtotal += $itemSubtotal;
      }

      if (!empty($errors)) {
        DB::rollBack();
        return response()->json([
          'success' => false,
          'message' => 'Validasi gagal',
          'errors' => $errors,
        ], 422);
      }

      // Calculate fees
      $deliveryFee = $request->delivery_fee ?? 0;
      $adminFee = $request->admin_fee ?? 0;
      $discount = $request->discount ?? 0;
      $totalAmount = max(0, $subtotal + $deliveryFee + $adminFee - $discount);

      // Handle prescription file upload
      $prescriptionFilePath = null;
      if ($request->hasFile('prescription_file')) {
        $prescriptionFile = $request->file('prescription_file');
        $prescriptionFilePath = $prescriptionFile->store('prescriptions', 'public');
      }

      // Handle transfer proof file upload
      $transferProofPath = null;
      if ($request->hasFile('transfer_proof')) {
        $transferProofFile = $request->file('transfer_proof');
        $transferProofPath = $transferProofFile->store('orders/transfer_proof', 'public');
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

      // Create order details and reduce stock
      foreach ($cartItems as $cartItem) {
        $product = $cartItem->product;
        $itemSubtotal = $cartItem->quantity * $product->selling_price;

        OrderDetail::create([
          'order_id' => $order->id,
          'product_id' => $product->id,
          'store_id' => $product->store_id,
          'product_name' => $product->name,
          'product_sku' => $product->sku,
          'unit_price' => $product->selling_price,
          'quantity' => $cartItem->quantity,
          'subtotal' => $itemSubtotal,
        ]);

        // Reduce stock
        $product->decrement('stock_quantity', $cartItem->quantity);
      }

      // Clear cart (soft delete)
      Cart::where('member_id', $member->id)->delete();

      DB::commit();

      // Load relationships for response
      $order->load([
        'member',
        'deliveryAddress.village',
        'paymentMethod',
        'orderDetails.product',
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
              ],
              'quantity' => $detail->quantity,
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
        'prescription_file' => $order->prescription_file ? asset('storage/' . $order->prescription_file) : null,
        'transfer_proof' => $order->transfer_proof ? asset('storage/' . $order->transfer_proof) : null,
        'order_notes' => $order->order_notes,
        'order_date' => $order->order_date->format('Y-m-d'),
        'stores' => $groupedByStore,
        'created_at' => $order->created_at->format('Y-m-d H:i:s'),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Pesanan berhasil dibuat',
        'data' => $responseData,
      ], 201);
    } catch (\Illuminate\Validation\ValidationException $e) {
      DB::rollBack();
      return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $e->errors(),
      ], 422);
    } catch (\Exception $e) {
      DB::rollBack();
      return response()->json([
        'success' => false,
        'message' => 'Gagal membuat pesanan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * List orders for authenticated member
   *
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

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

      // Use repository
      $orders = $this->orderRepository->getPaginatedByMember($member->id, $filters, $perPage);

      $formattedOrders = $orders->map(function ($order) {
        return [
          'id' => $order->id,
          'order_number' => $order->order_number,
          'status' => $order->status,
          'delivery_type' => $order->delivery_type,
          'total_amount' => (float) $order->total_amount,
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
          'created_at' => $order->created_at->format('Y-m-d H:i:s'),
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar pesanan berhasil diambil',
        'data' => [
          'orders' => $formattedOrders,
          'pagination' => [
            'current_page' => $orders->currentPage(),
            'last_page' => $orders->lastPage(),
            'per_page' => $orders->perPage(),
            'total' => $orders->total(),
            'from' => $orders->firstItem(),
            'to' => $orders->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar pesanan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get order detail
   *
   * @param string $id
   * @return JsonResponse
   */
  public function show(string $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      // Use repository
      $order = $this->orderRepository->findByIdAndMember($id, $member->id);

      if (!$order) {
        return response()->json([
          'success' => false,
          'message' => 'Pesanan tidak ditemukan',
        ], 404);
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
            'logo' => $store->logo ? asset('storage/' . $store->logo) : null,
          ],
          'items' => $details->map(function ($detail) {
            return [
              'id' => $detail->id,
              'product' => [
                'id' => $detail->product->id,
                'name' => $detail->product_name,
                'sku' => $detail->product_sku,
                'images' => $detail->product->images ? array_map(fn($image) => asset('storage/' . $image), $detail->product->images) : [],
              ],
              'quantity' => $detail->quantity,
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
        'payment_method' => $order->paymentMethod ? [
          'id' => $order->paymentMethod->id,
          'name' => $order->paymentMethod->name,
          'type' => $order->paymentMethod->type,
        ] : null,
        'prescription_file' => $order->prescription_file ? asset('storage/' . $order->prescription_file) : null,
        'transfer_proof' => $order->transfer_proof ? asset('storage/' . $order->transfer_proof) : null,
        'order_notes' => $order->order_notes,
        'cancellation_reason' => $order->cancellation_reason,
        'order_date' => $order->order_date->format('Y-m-d'),
        'confirmation_date' => $order->confirmation_date ? $order->confirmation_date->format('Y-m-d') : null,
        'delivery_date' => $order->delivery_date ? $order->delivery_date->format('Y-m-d') : null,
        'completed_date' => $order->completed_date ? $order->completed_date->format('Y-m-d') : null,
        'stores' => $groupedByStore,
        'created_at' => $order->created_at->format('Y-m-d H:i:s'),
        'updated_at' => $order->updated_at->format('Y-m-d H:i:s'),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail pesanan berhasil diambil',
        'data' => $responseData,
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail pesanan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Cancel order
   *
   * @param CancelOrderRequest $request
   * @param string $id
   * @return JsonResponse
   */
  public function cancel(CancelOrderRequest $request, string $id): JsonResponse
  {
    try {
      // Member is injected by EnsureMemberExists middleware
      $member = $request->attributes->get('member');

      $order = Order::where('member_id', $member->id)
        ->find($id);

      if (!$order) {
        return response()->json([
          'success' => false,
          'message' => 'Pesanan tidak ditemukan',
        ], 404);
      }

      // Only allow cancellation for pending or confirmed orders
      if (!in_array($order->status, ['pending', 'confirmed'])) {
        return response()->json([
          'success' => false,
          'message' => 'Pesanan tidak dapat dibatalkan karena sudah diproses',
        ], 422);
      }

      DB::beginTransaction();

      // Restore stock
      foreach ($order->orderDetails as $detail) {
        $product = Product::find($detail->product_id);
        if ($product) {
          $product->increment('stock_quantity', $detail->quantity);
        }
      }

      // Update order status using repository
      $this->orderRepository->cancel($order, $request->cancellation_reason ?? 'Dibatalkan oleh anggota');

      DB::commit();

      return response()->json([
        'success' => true,
        'message' => 'Pesanan berhasil dibatalkan',
        'data' => [
          'id' => $order->id,
          'order_number' => $order->order_number,
          'status' => 'cancelled',
          'cancellation_reason' => $request->cancellation_reason ?? 'Dibatalkan oleh anggota',
        ],
      ], 200);
    } catch (\Exception $e) {
      DB::rollBack();
      return response()->json([
        'success' => false,
        'message' => 'Gagal membatalkan pesanan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Confirm delivery (mark as completed by member)
   *
   * @param string $id
   * @return JsonResponse
   */
  public function confirmDelivery(string $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $order = Order::where('member_id', $member->id)
        ->find($id);

      if (!$order) {
        return response()->json([
          'success' => false,
          'message' => 'Pesanan tidak ditemukan',
        ], 404);
      }

      // Allow confirmation for both 'on_delivery' and 'delivered' statuses
      if (!in_array($order->status, ['on_delivery', 'delivered'])) {
        return response()->json([
          'success' => false,
          'message' => 'Pesanan hanya dapat dikonfirmasi saat status on_delivery atau delivered',
        ], 422);
      }

      // Use repository to confirm delivery
      $this->orderRepository->confirmDelivery($order);

      return response()->json([
        'success' => true,
        'message' => 'Pesanan telah berhasil dikonfirmasi sebagai selesai oleh anggota',
        'data' => [
          'id' => $order->id,
          'order_number' => $order->order_number,
          'status' => 'completed',
          'completed_date' => now()->format('Y-m-d'),
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengonfirmasi pesanan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
