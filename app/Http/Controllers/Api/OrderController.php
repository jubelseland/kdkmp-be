<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
  /**
   * Checkout - Create order from cart
   * 
   * @param Request $request
   * @return JsonResponse
   */
  public function checkout(Request $request): JsonResponse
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

      $request->validate([
        'delivery_type' => 'required|in:pickup,delivery',
        'delivery_address_id' => 'required_if:delivery_type,delivery|nullable|exists:member_addresses,id',
        'payment_method_id' => 'required|exists:payment_methods,id',
        'prescription_file' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        'transfer_proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        'order_notes' => 'nullable|string|max:1000',
        'delivery_fee' => 'nullable|numeric|min:0',
        'admin_fee' => 'nullable|numeric|min:0',
        'discount' => 'nullable|numeric|min:0',
      ]);

      // Get cart items
      $cartItems = Cart::where('member_id', $member->id)
        ->with(['product.store'])
        ->get();

      if ($cartItems->isEmpty()) {
        return response()->json([
          'success' => false,
          'message' => 'Keranjang kosong. Tidak dapat melakukan checkout',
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

        $deliveryAddress = MemberAddress::where('member_id', $member->id)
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

      // Create order
      $order = Order::create([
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
      $status = $request->get('status'); // pending, confirmed, processed, on_delivery, delivered, completed, cancelled
      $deliveryType = $request->get('delivery_type'); // pickup, delivery
      $startDate = $request->get('start_date');
      $endDate = $request->get('end_date');
      $search = $request->get('search'); // Search by order_number

      $query = Order::where('member_id', $member->id)
        ->with(['deliveryAddress.village', 'paymentMethod'])
        ->orderBy('created_at', 'desc');

      // Filter by status
      if ($status) {
        $statuses = is_array($status) ? $status : explode(',', $status);
        $query->whereIn('status', $statuses);
      }

      // Filter by delivery type
      if ($deliveryType) {
        $query->where('delivery_type', $deliveryType);
      }

      // Filter by date range
      if ($startDate) {
        $query->whereDate('order_date', '>=', $startDate);
      }
      if ($endDate) {
        $query->whereDate('order_date', '<=', $endDate);
      }

      // Search by order number
      if ($search) {
        $query->where('order_number', 'like', "%{$search}%");
      }

      $orders = $query->paginate($perPage);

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

      $order = Order::where('member_id', $member->id)
        ->with([
          'deliveryAddress.village',
          'paymentMethod',
          'orderDetails.product',
          'orderDetails.store',
        ])
        ->find($id);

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
   * @param Request $request
   * @param string $id
   * @return JsonResponse
   */
  public function cancel(Request $request, string $id): JsonResponse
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

      $request->validate([
        'cancellation_reason' => 'nullable|string|max:500',
      ]);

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

      // Update order status
      $order->update([
        'status' => 'cancelled',
        'cancellation_reason' => $request->cancellation_reason ?? 'Dibatalkan oleh anggota',
      ]);

      DB::commit();

      return response()->json([
        'success' => true,
        'message' => 'Pesanan berhasil dibatalkan',
        'data' => [
          'id' => $order->id,
          'order_number' => $order->order_number,
          'status' => $order->status,
          'cancellation_reason' => $order->cancellation_reason,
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
   * Confirm delivery (mark as delivered by member)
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

      // Only allow confirmation for on_delivery status
      if ($order->status !== 'on_delivery') {
        return response()->json([
          'success' => false,
          'message' => 'Pesanan hanya dapat dikonfirmasi saat status "on_delivery"',
        ], 422);
      }

      $order->update([
        'status' => 'delivered',
        'delivery_date' => now()->toDateString(),
      ]);

      return response()->json([
        'success' => true,
        'message' => 'Pesanan berhasil dikonfirmasi sebagai diterima',
        'data' => [
          'id' => $order->id,
          'order_number' => $order->order_number,
          'status' => $order->status,
          'delivery_date' => $order->delivery_date->format('Y-m-d'),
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
