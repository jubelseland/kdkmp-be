<?php

namespace App\Http\Controllers\Api\Courier;

use App\Http\Controllers\Controller;
use App\Http\Requests\Courier\UpdateDeliveryStatusRequest;
use App\Http\Requests\Courier\RequestWithdrawalRequest;
use App\Http\Requests\Courier\AddBankAccountRequest;
use App\Http\Requests\Courier\UpdateBankAccountRequest;
use App\Http\Resources\Courier\CourierProfileResource;
use App\Http\Resources\Courier\CourierOrderResource;
use App\Http\Resources\Courier\CourierOrderDetailResource;
use App\Http\Resources\Courier\CourierWalletResource;
use App\Http\Resources\Courier\CourierWalletTransactionResource;
use App\Http\Resources\Courier\CourierBankAccountResource;
use App\Http\Resources\Courier\CourierWithdrawalResource;
use App\Http\Resources\Courier\CourierEducationContentResource;
use App\Http\Resources\Courier\DeliveryTrackingResource;
use App\Repositories\Contracts\CourierRepositoryInterface;
use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\CourierEducationContent;
use App\Models\DeliveryTracking;
use App\Models\CourierWithdrawal;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Services\FirebaseService;

class CourierController extends Controller
{
    use ApiResponse;

    protected $courierRepository;
    protected FirebaseService $firebase;

    public function __construct(
        CourierRepositoryInterface $courierRepository,
        FirebaseService $firebase
    ) {
        $this->courierRepository = $courierRepository;
        $this->firebase = $firebase;
    }

    /**
     * Get authenticated courier or return 404
     */
    protected function getCourier(): ?Courier
    {
        $user = Auth::user();
        return $this->courierRepository->findByUserId($user->id);
    }

    /**
     * Get courier profile
     * GET /api/courier/profile
     */
    public function profile(): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            // Get or create wallet
            $wallet = $courier->getOrCreateWallet();
            $courier->load('wallet');

            return $this->resourceResponse(
                new CourierProfileResource($courier),
                'Data profil berhasil diambil'
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil data profil', $e->getMessage());
        }
    }

    public function profileTest()
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return response()->json([
                    'message' => 'tidak ditemukan',
                ]);
            }

            // Get or create wallet
            // $wallet = $courier->getOrCreateWallet();
            // $courier->load('wallet');

            // return $this->resourceResponse(
            //     new CourierProfileResource($courier),
            //     'Data profil berhasil diambil'
            // );
            return response()->json([
                'message' => 'FCM token updated for courier',
                'data' => $courier,
            ]);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil data profil', $e->getMessage());
        }
    }

    /**
     * Get assigned orders (orderan yang di-assign ke kurir)
     * GET /api/courier/orders
     */
    public function getOrders(Request $request): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $filters = [];
            if ($request->has('status')) {
                $filters['status'] = $request->get('status');
            }

            // Filter by payment method type (e.g., 'cash' for COD orders)
            if ($request->has('payment_method_type')) {
                $filters['payment_method_type'] = $request->get('payment_method_type');
            }

            // Filter by date range
            if ($request->has('from_date')) {
                $filters['from_date'] = $request->get('from_date');
            }

            if ($request->has('to_date')) {
                $filters['to_date'] = $request->get('to_date');
            }

            $perPage = $request->get('per_page', 15);
            $orders = $this->courierRepository->getPaginatedOrdersByCourier($courier->id, $filters, $perPage);

            $resourceCollection = CourierOrderResource::collection($orders->items());

            return $this->paginatedResponse(
                $resourceCollection,
                'Daftar pesanan berhasil diambil',
                $orders
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil data pesanan', $e->getMessage());
        }
    }

    /**
     * Get order detail
     * GET /api/courier/orders/{id}
     */
    public function getOrderDetail(string $id): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $order = $this->courierRepository->findOrderByIdAndCourier((int) $id, $courier->id);

            if (!$order) {
                return $this->notFoundResponse('Pesanan tidak ditemukan');
            }

            // Sort tracking history by created_at
            $order->deliveryTrackings = $order->deliveryTrackings->sortBy('created_at')->values();

            return $this->resourceResponse(
                new CourierOrderDetailResource($order),
                'Detail pesanan berhasil diambil'
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil detail pesanan', $e->getMessage());
        }
    }

    /**
     * Update delivery status (pickup, on the way, arrived, delivered)
     * POST /api/courier/orders/{id}/update-status
     */
    public function updateDeliveryStatus(UpdateDeliveryStatusRequest $request, string $id): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $order = $this->courierRepository->findOrderByIdAndCourier((int) $id, $courier->id);

            if (!$order) {
                return $this->notFoundResponse('Pesanan tidak ditemukan');
            }

            // Validation will be handled by UpdateDeliveryStatusRequest
            // But we add additional check here for safety
            $currentStatus = DeliveryTracking::getLatestStatusForOrder($order->id);

            // If no tracking exists yet, consider it as 'assigned'
            if ($currentStatus === null) {
                $currentStatus = DeliveryTracking::STATUS_ASSIGNED;
            }

            // Validate status transition (additional safety check)
            if (!DeliveryTracking::isValidStatusTransition($currentStatus, $request->status, $order->id)) {
                $validNextStatuses = DeliveryTracking::getValidNextStatuses($currentStatus, $order->id);
                $validNextStatusesText = implode('", "', $validNextStatuses);

                return $this->errorResponse(
                    "Status tidak dapat diubah. Status berikutnya yang valid: \"" . $validNextStatusesText . "\"",
                    422
                );
            }

            // Validate photo requirement (additional safety check)
            if (DeliveryTracking::isPhotoRequired($request->status) && !$request->hasFile('photo')) {
                $photoRequirement = match ($request->status) {
                    'picked_up' => 'bukti pengambilan paket',
                    'delivered' => 'bukti pengiriman',
                    default => 'foto',
                };

                return $this->errorResponse(
                    "Foto {$photoRequirement} wajib diupload untuk status \"{$request->status}\"",
                    422
                );
            }

            DB::beginTransaction();

            try {
                // Upload photo (required for picked_up and delivered)
                $photoPath = null;
                if ($request->hasFile('photo')) {
                    $photoPath = $request->file('photo')->store('delivery_tracking', 'public');
                }

                // Auto-generate notes based on status, atau gunakan notes dari request jika ada
                $notes = $request->input('notes') ?? DeliveryTracking::getDefaultNotesForStatus($request->status);

                // Create delivery tracking entry
                $tracking = DeliveryTracking::create([
                    'order_id' => $order->id,
                    'courier_id' => $courier->id,
                    'status' => $request->status,
                    'notes' => $notes,
                    'latitude' => $request->latitude,
                    'longitude' => $request->longitude,
                    'photo' => $photoPath,
                ]);

                // Auto-update order status to 'delivered' if tracking status is 'delivered'
                if ($request->status === DeliveryTracking::STATUS_DELIVERED) {
                    // DeliveryTrackingObserver will handle this, but we ensure it here too
                    if ($order->status !== 'delivered' && $order->status !== 'completed') {
                        $order->update(['status' => 'delivered']);
                    }
                }

                DB::commit();

                $message = match ($request->status) {
                    'picked_up' => 'Status berhasil diupdate: Paket telah diambil dari toko',
                    'on_the_way' => 'Status berhasil diupdate: Sedang dalam perjalanan',
                    'arrived' => 'Status berhasil diupdate: Sudah sampai di lokasi tujuan',
                    'delivered' => 'Status berhasil diupdate: Paket telah diterima',
                    'on_hold' => 'Status berhasil diupdate: Pengiriman ditunda sementara',
                    default => 'Status pengiriman berhasil diupdate',
                };

                return $this->resourceResponse(
                    new DeliveryTrackingResource($tracking),
                    $message,
                    200
                );
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengupdate status pengiriman', $e->getMessage());
        }
    }

    /**
     * Get wallet balance and history
     * GET /api/courier/wallet
     */
    public function getWallet(): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $wallet = $courier->getOrCreateWallet();

            return $this->resourceResponse(
                new CourierWalletResource($wallet),
                'Data wallet berhasil diambil'
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil data wallet', $e->getMessage());
        }
    }

    /**
     * Get wallet transaction history
     * GET /api/courier/wallet/transactions
     */
    public function getWalletTransactions(Request $request): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $wallet = $courier->getOrCreateWallet();

            // Build query
            $query = $wallet->transactions();

            // Filter by type if provided
            if ($request->has('type') && in_array($request->get('type'), ['credit', 'debit'])) {
                $query->where('type', $request->get('type'));
            }

            // Filter by reference_type if provided
            if ($request->has('reference_type')) {
                $query->where('reference_type', $request->get('reference_type'));
            }

            // Filter by date range if provided
            if ($request->has('start_date')) {
                $query->whereDate('created_at', '>=', $request->get('start_date'));
            }

            if ($request->has('end_date')) {
                $query->whereDate('created_at', '<=', $request->get('end_date'));
            }

            // Order by latest first
            $query->orderBy('created_at', 'desc');

            // Paginate
            $perPage = $request->get('per_page', 15);
            $transactions = $query->paginate($perPage);

            $resourceCollection = CourierWalletTransactionResource::collection($transactions->items());

            return $this->paginatedResponse(
                $resourceCollection,
                'Riwayat transaksi wallet berhasil diambil',
                $transactions
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil riwayat transaksi wallet', $e->getMessage());
        }
    }

    /**
     * Request withdrawal
     * POST /api/courier/wallet/withdraw
     */
    public function requestWithdrawal(RequestWithdrawalRequest $request): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $wallet = $courier->getOrCreateWallet();

            // Check if available balance is sufficient (considering pending withdrawals)
            if (!$wallet->hasSufficientAvailableBalance($request->amount)) {
                $availableBalance = $wallet->getAvailableBalance();
                $pendingWithdrawals = $wallet->getPendingWithdrawalsTotal();

                return $this->errorResponse(
                    'Saldo tersedia tidak mencukupi',
                    400,
                    [
                        'current_balance' => (int) $wallet->balance,
                        'pending_withdrawals' => (int) $pendingWithdrawals,
                        'available_balance' => (int) $availableBalance,
                        'requested_amount' => (int) $request->amount,
                    ]
                );
            }

            DB::beginTransaction();

            try {
                // Verify bank account belongs to courier
                $bankAccount = $this->courierRepository->findBankAccountByIdAndCourier(
                    $request->courier_bank_id,
                    $courier->id
                );

                if (!$bankAccount) {
                    DB::rollBack();
                    return $this->notFoundResponse('Rekening bank tidak ditemukan');
                }

                // Create withdrawal request
                $withdrawal = CourierWithdrawal::create([
                    'cooperative_id' => $courier->cooperative_id,
                    'courier_id' => $courier->id,
                    'courier_bank_id' => $request->courier_bank_id,
                    'amount' => $request->amount,
                    'notes' => $request->notes,
                    'status' => 'requested',
                    'request_date' => now(),
                ]);

                $withdrawal->load('courierBank');

                DB::commit();

                return $this->resourceResponse(
                    new CourierWithdrawalResource($withdrawal),
                    'Permintaan penarikan berhasil dibuat',
                    201
                );
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal membuat permintaan penarikan', $e->getMessage());
        }
    }

    /**
     * Get withdrawal history
     * GET /api/courier/wallet/withdrawals
     */
    public function getWithdrawals(Request $request): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $filters = [];
            if ($request->has('status')) {
                $filters['status'] = $request->get('status');
            }

            $perPage = $request->get('per_page', 15);
            $withdrawals = $this->courierRepository->getPaginatedWithdrawalsByCourier($courier->id, $filters, $perPage);

            $resourceCollection = CourierWithdrawalResource::collection($withdrawals->items());

            return $this->paginatedResponse(
                $resourceCollection,
                'Riwayat penarikan berhasil diambil',
                $withdrawals
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil riwayat penarikan', $e->getMessage());
        }
    }

    /**
     * Get courier bank accounts
     * GET /api/courier/bank-accounts
     */
    public function getBankAccounts(): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $bankAccounts = $this->courierRepository->getBankAccountsByCourier($courier->id);

            return $this->successResponse(
                CourierBankAccountResource::collection($bankAccounts),
                'Data rekening bank berhasil diambil'
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil data rekening bank', $e->getMessage());
        }
    }

    /**
     * Add new bank account
     * POST /api/courier/bank-accounts
     */
    public function addBankAccount(AddBankAccountRequest $request): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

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
                $totalAccounts = $this->courierRepository->getBankAccountsByCourier($courier->id)->count();
                if ($totalAccounts === 1) {
                    $bankAccount->is_primary = true;
                    $bankAccount->save();
                }

                DB::commit();

                return $this->resourceResponse(
                    new CourierBankAccountResource($bankAccount),
                    'Rekening bank berhasil ditambahkan',
                    201
                );
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal menambahkan rekening bank', $e->getMessage());
        }
    }

    /**
     * Update bank account
     * PUT /api/courier/bank-accounts/{id}
     */
    public function updateBankAccount(UpdateBankAccountRequest $request, string $id): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $bankAccount = $this->courierRepository->findBankAccountByIdAndCourier((int) $id, $courier->id);

            if (!$bankAccount) {
                return $this->notFoundResponse('Rekening bank tidak ditemukan');
            }

            // Check if bank account is used in any withdrawal and account_number is being changed
            if ($request->has('account_number') && $request->account_number !== $bankAccount->account_number) {
                if ($this->courierRepository->isBankAccountUsedInWithdrawal((int) $id)) {
                    return $this->errorResponse(
                        'Nomor rekening tidak dapat diubah karena rekening sudah digunakan untuk penarikan',
                        400
                    );
                }
            }

            // Check for duplicate account number (same bank_name + account_number for this courier)
            if ($request->has('account_number') || $request->has('bank_name')) {
                $accountNumber = $request->account_number ?? $bankAccount->account_number;
                $bankName = $request->bank_name ?? $bankAccount->bank_name;

                $existingAccount = CourierBankAccount::where('courier_id', $courier->id)
                    ->where('id', '!=', $id)
                    ->where('account_number', $accountNumber)
                    ->where('bank_name', $bankName)
                    ->first();

                if ($existingAccount) {
                    return $this->errorResponse(
                        'Rekening bank dengan nomor tersebut sudah terdaftar',
                        422
                    );
                }
            }

            DB::beginTransaction();

            try {
                $updateData = [];

                if ($request->has('bank_name')) {
                    $updateData['bank_name'] = $request->bank_name;
                }

                if ($request->has('account_number')) {
                    $updateData['account_number'] = $request->account_number;
                }

                if ($request->has('account_holder_name')) {
                    $updateData['account_holder_name'] = $request->account_holder_name;
                }

                if ($request->has('is_primary')) {
                    $updateData['is_primary'] = $request->is_primary ?? false;
                }

                $bankAccount->update($updateData);

                // If set as primary, unset others
                if (isset($updateData['is_primary']) && $updateData['is_primary']) {
                    $bankAccount->setPrimary();
                }

                DB::commit();

                // Refresh to get updated data
                $bankAccount->refresh();

                return $this->resourceResponse(
                    new CourierBankAccountResource($bankAccount),
                    'Rekening bank berhasil diperbarui'
                );
            } catch (\Exception $e) {
                DB::rollBack();
                throw $e;
            }
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal memperbarui rekening bank', $e->getMessage());
        }
    }

    /**
     * Set bank account as primary
     * PUT /api/courier/bank-accounts/{id}/set-primary
     */
    public function setPrimaryBankAccount(string $id): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $bankAccount = $this->courierRepository->findBankAccountByIdAndCourier((int) $id, $courier->id);

            if (!$bankAccount) {
                return $this->notFoundResponse('Rekening bank tidak ditemukan');
            }

            $bankAccount->setPrimary();

            return $this->successResponse(
                null,
                'Rekening bank berhasil diatur sebagai utama'
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengatur rekening bank utama', $e->getMessage());
        }
    }

    /**
     * Delete bank account
     * DELETE /api/courier/bank-accounts/{id}
     */
    public function deleteBankAccount(string $id): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $bankAccount = $this->courierRepository->findBankAccountByIdAndCourier((int) $id, $courier->id);

            if (!$bankAccount) {
                return $this->notFoundResponse('Rekening bank tidak ditemukan');
            }

            // Check if bank account is used in any withdrawal
            if ($this->courierRepository->isBankAccountUsedInWithdrawal((int) $id)) {
                return $this->errorResponse(
                    'Rekening bank tidak dapat dihapus karena sudah digunakan untuk penarikan',
                    400
                );
            }

            $wasPrimary = $bankAccount->is_primary;
            $bankAccount->delete();

            // If deleted account was primary, set another as primary
            if ($wasPrimary) {
                $newPrimary = $this->courierRepository->getBankAccountsByCourier($courier->id)->first();
                if ($newPrimary) {
                    $newPrimary->setPrimary();
                }
            }

            return $this->successResponse(
                null,
                'Rekening bank berhasil dihapus'
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal menghapus rekening bank', $e->getMessage());
        }
    }

    /**
     * Get education contents list (published only)
     * GET /api/courier/education-contents
     */
    public function getEducationContents(Request $request): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $perPage = $request->get('per_page', 15);
            $search = $request->get('search');

            // Query konten yang published untuk cooperative kurir
            $query = CourierEducationContent::where('cooperative_id', $courier->cooperative_id)
                ->where('status', CourierEducationContent::STATUS_PUBLISHED)
                ->with('author:id,name')
                ->orderBy('published_at', 'desc');

            // Search by title or description
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $contents = $query->paginate($perPage);

            $resourceCollection = CourierEducationContentResource::collection($contents->items());

            return $this->paginatedResponse(
                $resourceCollection,
                'Daftar konten edukasi berhasil diambil',
                $contents
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar konten edukasi', $e->getMessage());
        }
    }

    /**
     * Get education content detail
     * GET /api/courier/education-contents/{id}
     */
    public function getEducationContentDetail(string $id): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $content = CourierEducationContent::where('id', $id)
                ->where('cooperative_id', $courier->cooperative_id)
                ->where('status', CourierEducationContent::STATUS_PUBLISHED)
                ->with('author:id,name')
                ->first();

            if (!$content) {
                return $this->notFoundResponse('Konten edukasi tidak ditemukan');
            }

            return $this->resourceResponse(
                new CourierEducationContentResource($content),
                'Detail konten edukasi berhasil diambil'
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil detail konten edukasi', $e->getMessage());
        }
    }

    /**
     * Toggle courier availability status (online/offline)
     * PUT /api/courier/toggle-availability
     */
    public function toggleAvailability(): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            // Toggle is_available
            $courier->is_available = !$courier->is_available;
            $courier->save();

            $status = $courier->is_available ? 'online' : 'offline';
            $message = $courier->is_available
                ? 'Anda sekarang online dan dapat menerima orderan'
                : 'Anda sekarang offline dan tidak akan menerima orderan baru';

            return $this->successResponse(
                [
                    'is_available' => $courier->is_available,
                    'status' => $status,
                ],
                $message
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengubah status ketersediaan', $e->getMessage());
        }
    }

    /**
     * Get courier statistics for dashboard
     * GET /api/courier/statistics
     */
    public function getStatistics(): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $statistics = $this->courierRepository->getCourierStatistics($courier->id);

            return $this->successResponse(
                $statistics,
                'Statistik berhasil diambil'
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Gagal mengambil statistik', $e->getMessage());
        }
    }

    public function updateFcmToken(Request $request)
    {
        $request->validate([
            'fcm_token' => 'required|string',
            'device_type' => 'required|string',
        ]);

        // FIX: Ambil ID dari user yang sedang login (via Token), bukan dari input body
        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $courier = Courier::where('user_id', $user->id)->first();

        if (!$courier) {
            return response()->json([
                'message' => 'Courier not found for this user'
            ], 404);
        }

        $courier->update([
            'fcm_token' => $request->fcm_token,
            'device_type' => $request->device_type,
        ]);

        return response()->json([
            'message' => 'FCM token updated for courier',
        ]);
    }
    public function assignCourier(int $orderId, $courierUserId, FirebaseService $firebase)
    {
        // 1️⃣ Update order
        // $order = Order::findOrFail($orderId);
        // $order->courier_user_id = $courierUserId;
        // $order->status = 'assigned';
        // $order->save();

        // 2️⃣ Ambil courier by user_id
        $courier = Courier::where('user_id', $courierUserId)->first();

        if (!$courier || !$courier->fcm_token) {
            return response()->json([
                'message' => 'Courier or FCM token not found'
            ], 404);
        }

        // 3️⃣ Kirim notifikasi ke courier
        $firebase->sendNotification(
            $courier->fcm_token,
            'Order Baru',
            'Ada order baru untuk kamu',
            [
                'order_id' => (string) $orderId,
                'type' => 'NEW_ORDER'
            ]
        );

        return response()->json([
            'message' => 'Courier assigned & notification sent'
        ]);
    }
}
