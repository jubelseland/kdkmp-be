<?php

namespace App\Http\Controllers\Api\Courier;

use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\Order;
use App\Models\DeliveryTracking;
use App\Models\CourierWithdrawal;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CourierController extends Controller
{
    /**
     * Get courier profile
     * GET /api/courier/profile
     */
    public function profile(): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            // Get or create wallet
            $wallet = $courier->getOrCreateWallet();

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $courier->id,
                    'code' => $courier->code,
                    'name' => $courier->name,
                    'phone' => $courier->phone,
                    'vehicle_type' => $courier->vehicle_type,
                    'vehicle_number' => $courier->vehicle_number,
                    'photo' => $courier->photo ? asset('storage/' . $courier->photo) : null,
                    'is_available' => $courier->is_available,
                    'total_deliveries' => $courier->total_deliveries,
                    'wallet' => [
                        'balance' => (float) $wallet->balance,
                        'total_earned' => (float) $wallet->total_earned,
                        'total_withdrawn' => (float) $wallet->total_withdrawn,
                    ],
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data profil',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get assigned orders (orderan yang di-assign ke kurir)
     * GET /api/courier/orders
     */
    public function getOrders(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $perPage = $request->get('per_page', 15);
            $status = $request->get('status'); // Filter by delivery tracking status

            $query = Order::where('courier_id', $courier->id)
                ->with([
                    'member',
                    'deliveryAddress',
                    'orderDetails.product',
                    'latestDeliveryTracking',
                ])
                ->orderBy('created_at', 'desc');

            // Filter by delivery tracking status if provided
            if ($status) {
                $query->whereHas('latestDeliveryTracking', function ($q) use ($status) {
                    $q->where('status', $status);
                });
            }

            $orders = $query->paginate($perPage);

            $data = $orders->map(function ($order) {
                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'tracking_number' => $order->tracking_number,
                    'status' => $order->status,
                    'delivery_fee' => (float) $order->delivery_fee,
                    'total_amount' => (float) $order->total_amount,
                    'order_date' => $order->order_date,
                    'member' => [
                        'name' => $order->member->full_name,
                        'phone' => $order->member->phone,
                    ],
                    'delivery_address' => $order->deliveryAddress ? [
                        'recipient_name' => $order->deliveryAddress->recipient_name,
                        'phone' => $order->deliveryAddress->phone,
                        'full_address' => $order->deliveryAddress->full_address,
                        'latitude' => $order->deliveryAddress->latitude,
                        'longitude' => $order->deliveryAddress->longitude,
                    ] : null,
                    'latest_tracking' => $order->latestDeliveryTracking ? [
                        'status' => $order->latestDeliveryTracking->status,
                        'notes' => $order->latestDeliveryTracking->notes,
                        'updated_at' => $order->latestDeliveryTracking->updated_at->format('Y-m-d H:i:s'),
                    ] : null,
                    'items_count' => $order->orderDetails->count(),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'pagination' => [
                    'current_page' => $orders->currentPage(),
                    'last_page' => $orders->lastPage(),
                    'per_page' => $orders->perPage(),
                    'total' => $orders->total(),
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data pesanan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get order detail
     * GET /api/courier/orders/{id}
     */
    public function getOrderDetail(string $id): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $order = Order::where('courier_id', $courier->id)
                ->with([
                    'member',
                    'deliveryAddress',
                    'orderDetails.product',
                    'deliveryTrackings',
                ])
                ->find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pesanan tidak ditemukan',
                ], 404);
            }

            // Format tracking history
            $trackingHistory = $order->deliveryTrackings->map(function ($tracking) {
                return [
                    'id' => $tracking->id,
                    'status' => $tracking->status,
                    'notes' => $tracking->notes,
                    'latitude' => $tracking->latitude,
                    'longitude' => $tracking->longitude,
                    'photo' => $tracking->photo ? asset('storage/' . $tracking->photo) : null,
                    'created_at' => $tracking->created_at->format('Y-m-d H:i:s'),
                ];
            })->sortBy('created_at')->values();

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'tracking_number' => $order->tracking_number,
                    'status' => $order->status,
                    'delivery_fee' => (float) $order->delivery_fee,
                    'total_amount' => (float) $order->total_amount,
                    'order_date' => $order->order_date,
                    'order_notes' => $order->order_notes,
                    'courier_notes' => $order->courier_notes,
                    'member' => [
                        'name' => $order->member->full_name,
                        'phone' => $order->member->phone,
                    ],
                    'delivery_address' => $order->deliveryAddress ? [
                        'recipient_name' => $order->deliveryAddress->recipient_name,
                        'phone' => $order->deliveryAddress->phone,
                        'full_address' => $order->deliveryAddress->full_address,
                        'latitude' => $order->deliveryAddress->latitude,
                        'longitude' => $order->deliveryAddress->longitude,
                        'notes' => $order->deliveryAddress->notes,
                    ] : null,
                    'items' => $order->orderDetails->map(function ($detail) {
                        return [
                            'product_name' => $detail->product->name,
                            'quantity' => $detail->quantity,
                            'price' => (float) $detail->price,
                            'subtotal' => (float) $detail->subtotal,
                        ];
                    }),
                    'tracking_history' => $trackingHistory,
                ],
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
     * Update delivery status (pickup, on the way, arrived, delivered)
     * POST /api/courier/orders/{id}/update-status
     */
    public function updateDeliveryStatus(Request $request, string $id): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $request->validate([
                'status' => 'required|in:picked_up,on_the_way,arrived,delivered',
                'notes' => 'nullable|string|max:500',
                'latitude' => 'nullable|numeric|between:-90,90',
                'longitude' => 'nullable|numeric|between:-180,180',
                'photo' => 'nullable|image|mimes:jpeg,png,jpg|max:2048',
            ]);

            $order = Order::where('courier_id', $courier->id)->find($id);

            if (!$order) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pesanan tidak ditemukan',
                ], 404);
            }

            DB::beginTransaction();

            try {
                // Upload photo if provided
                $photoPath = null;
                if ($request->hasFile('photo')) {
                    $photoPath = $request->file('photo')->store('delivery_tracking', 'public');
                }

                // Create delivery tracking entry
                $tracking = DeliveryTracking::create([
                    'order_id' => $order->id,
                    'courier_id' => $courier->id,
                    'status' => $request->status,
                    'notes' => $request->notes,
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'photo' => $photoPath,
                ]);

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Status pengiriman berhasil diupdate',
                    'data' => [
                        'tracking_id' => $tracking->id,
                        'status' => $tracking->status,
                        'notes' => $tracking->notes,
                        'photo' => $tracking->photo ? asset('storage/' . $tracking->photo) : null,
                        'created_at' => $tracking->created_at->format('Y-m-d H:i:s'),
                    ],
                ], 200);
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengupdate status pengiriman',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get wallet balance and history
     * GET /api/courier/wallet
     */
    public function getWallet(): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $wallet = $courier->getOrCreateWallet();

            return response()->json([
                'success' => true,
                'data' => [
                    'balance' => (float) $wallet->balance,
                    'total_earned' => (float) $wallet->total_earned,
                    'total_withdrawn' => (float) $wallet->total_withdrawn,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data wallet',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Request withdrawal
     * POST /api/courier/wallet/withdraw
     */
    public function requestWithdrawal(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $request->validate([
                'amount' => 'required|numeric|min:10000',
                'courier_bank_id' => 'required|exists:courier_bank_accounts,id',
                'notes' => 'nullable|string|max:500',
            ]);

            $wallet = $courier->getOrCreateWallet();

            // Check if balance is sufficient
            if (!$wallet->hasSufficientBalance($request->amount)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Saldo tidak mencukupi',
                    'data' => [
                        'current_balance' => (float) $wallet->balance,
                        'requested_amount' => (float) $request->amount,
                    ],
                ], 400);
            }

            DB::beginTransaction();

            try {
                // Verify bank account belongs to courier
                $bankAccount = CourierBankAccount::where('id', $request->courier_bank_id)
                    ->where('courier_id', $courier->id)
                    ->first();

                if (!$bankAccount) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Rekening bank tidak ditemukan',
                    ], 404);
                }

                // Create withdrawal request
                $withdrawal = CourierWithdrawal::create([
                    'courier_id' => $courier->id,
                    'courier_bank_id' => $request->courier_bank_id,
                    'amount' => $request->amount,
                    'notes' => $request->notes,
                    'status' => 'requested',
                    'request_date' => now(),
                ]);

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Permintaan penarikan berhasil dibuat',
                    'data' => [
                        'withdrawal_id' => $withdrawal->id,
                        'withdrawal_number' => $withdrawal->withdrawal_number,
                        'amount' => (float) $withdrawal->amount,
                        'status' => $withdrawal->status,
                        'request_date' => $withdrawal->request_date->format('Y-m-d'),
                    ],
                ], 201);
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat permintaan penarikan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get withdrawal history
     * GET /api/courier/wallet/withdrawals
     */
    public function getWithdrawals(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $perPage = $request->get('per_page', 15);
            $status = $request->get('status'); // Filter by status

            $query = CourierWithdrawal::with('courierBank')
                ->where('courier_id', $courier->id)
                ->orderBy('created_at', 'desc');

            if ($status) {
                $query->where('status', $status);
            }

            $withdrawals = $query->paginate($perPage);

            $data = $withdrawals->map(function ($withdrawal) {
                return [
                    'id' => $withdrawal->id,
                    'withdrawal_number' => $withdrawal->withdrawal_number,
                    'amount' => (float) $withdrawal->amount,
                    'status' => $withdrawal->status,
                    'bank_account' => $withdrawal->courierBank ? [
                        'bank_name' => $withdrawal->courierBank->bank_name,
                        'account_number' => $withdrawal->courierBank->account_number,
                        'account_holder_name' => $withdrawal->courierBank->account_holder_name,
                    ] : null,
                    'request_date' => $withdrawal->request_date->format('Y-m-d'),
                    'approval_date' => $withdrawal->approval_date?->format('Y-m-d'),
                    'disbursement_date' => $withdrawal->disbursement_date?->format('Y-m-d'),
                    'approval_notes' => $withdrawal->approval_notes,
                    'bank_reference_number' => $withdrawal->bank_reference_number,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
                'pagination' => [
                    'current_page' => $withdrawals->currentPage(),
                    'last_page' => $withdrawals->lastPage(),
                    'per_page' => $withdrawals->perPage(),
                    'total' => $withdrawals->total(),
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil riwayat penarikan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get courier bank accounts
     * GET /api/courier/bank-accounts
     */
    public function getBankAccounts(): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $bankAccounts = CourierBankAccount::where('courier_id', $courier->id)
                ->orderBy('is_primary', 'desc')
                ->orderBy('created_at', 'desc')
                ->get();

            $data = $bankAccounts->map(function ($account) {
                return [
                    'id' => $account->id,
                    'bank_name' => $account->bank_name,
                    'account_number' => $account->account_number,
                    'account_holder_name' => $account->account_holder_name,
                    'is_primary' => $account->is_primary,
                    'created_at' => $account->created_at->format('Y-m-d H:i:s'),
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil data rekening bank',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Add new bank account
     * POST /api/courier/bank-accounts
     */
    public function addBankAccount(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $request->validate([
                'bank_name' => 'required|string|max:100',
                'account_number' => 'required|string|max:50',
                'account_holder_name' => 'required|string|max:255',
                'is_primary' => 'nullable|boolean',
            ]);

            DB::beginTransaction();

            try {
                $bankAccount = CourierBankAccount::create([
                    'courier_id' => $courier->id,
                    'bank_name' => $request->bank_name,
                    'account_number' => $request->account_number,
                    'account_holder_name' => $request->account_holder_name,
                    'is_primary' => $request->is_primary ?? false,
                ]);

                // If set as primary, unset others
                if ($bankAccount->is_primary) {
                    $bankAccount->setPrimary();
                }

                // If this is the first bank account, set as primary
                $totalAccounts = CourierBankAccount::where('courier_id', $courier->id)->count();
                if ($totalAccounts === 1) {
                    $bankAccount->is_primary = true;
                    $bankAccount->save();
                }

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Rekening bank berhasil ditambahkan',
                    'data' => [
                        'id' => $bankAccount->id,
                        'bank_name' => $bankAccount->bank_name,
                        'account_number' => $bankAccount->account_number,
                        'account_holder_name' => $bankAccount->account_holder_name,
                        'is_primary' => $bankAccount->is_primary,
                    ],
                ], 201);
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menambahkan rekening bank',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Set bank account as primary
     * PUT /api/courier/bank-accounts/{id}/set-primary
     */
    public function setPrimaryBankAccount(string $id): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $bankAccount = CourierBankAccount::where('id', $id)
                ->where('courier_id', $courier->id)
                ->first();

            if (!$bankAccount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rekening bank tidak ditemukan',
                ], 404);
            }

            $bankAccount->setPrimary();

            return response()->json([
                'success' => true,
                'message' => 'Rekening bank berhasil diatur sebagai utama',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengatur rekening bank utama',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete bank account
     * DELETE /api/courier/bank-accounts/{id}
     */
    public function deleteBankAccount(string $id): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $bankAccount = CourierBankAccount::where('id', $id)
                ->where('courier_id', $courier->id)
                ->first();

            if (!$bankAccount) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rekening bank tidak ditemukan',
                ], 404);
            }

            // Check if bank account is used in any withdrawal
            $hasWithdrawals = CourierWithdrawal::where('courier_bank_id', $id)->exists();

            if ($hasWithdrawals) {
                return response()->json([
                    'success' => false,
                    'message' => 'Rekening bank tidak dapat dihapus karena sudah digunakan untuk penarikan',
                ], 400);
            }

            $wasPrimary = $bankAccount->is_primary;
            $bankAccount->delete();

            // If deleted account was primary, set another as primary
            if ($wasPrimary) {
                $newPrimary = CourierBankAccount::where('courier_id', $courier->id)->first();
                if ($newPrimary) {
                    $newPrimary->setPrimary();
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Rekening bank berhasil dihapus',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus rekening bank',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Toggle courier availability status (online/offline)
     * PUT /api/courier/toggle-availability
     */
    public function toggleAvailability(): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            // Toggle is_available
            $courier->is_available = !$courier->is_available;
            $courier->save();

            $status = $courier->is_available ? 'online' : 'offline';
            $message = $courier->is_available
                ? 'Anda sekarang online dan dapat menerima orderan'
                : 'Anda sekarang offline dan tidak akan menerima orderan baru';

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'is_available' => $courier->is_available,
                    'status' => $status,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengubah status ketersediaan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Set courier availability status
     * PUT /api/courier/set-availability
     */
    public function setAvailability(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $courier = $user->courier;

            if (!$courier) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data kurir tidak ditemukan',
                ], 404);
            }

            $request->validate([
                'is_available' => 'required|boolean',
            ]);

            $courier->is_available = $request->is_available;
            $courier->save();

            $status = $courier->is_available ? 'online' : 'offline';
            $message = $courier->is_available
                ? 'Anda sekarang online dan dapat menerima orderan'
                : 'Anda sekarang offline dan tidak akan menerima orderan baru';

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => [
                    'is_available' => $courier->is_available,
                    'status' => $status,
                ],
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengubah status ketersediaan',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
