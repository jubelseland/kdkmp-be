<?php

namespace App\Http\Controllers\Api\Courier;

use App\Http\Controllers\Controller;
use App\Http\Requests\Courier\UpdateDeliveryStatusRequest;
use App\Http\Requests\Courier\RequestWithdrawalRequest;
use App\Http\Requests\Courier\AddBankAccountRequest;
use App\Http\Requests\Courier\SetAvailabilityRequest;
use App\Http\Resources\Courier\CourierProfileResource;
use App\Http\Resources\Courier\CourierOrderResource;
use App\Http\Resources\Courier\CourierOrderDetailResource;
use App\Http\Resources\Courier\CourierWalletResource;
use App\Http\Resources\Courier\CourierBankAccountResource;
use App\Http\Resources\Courier\CourierWithdrawalResource;
use App\Http\Resources\Courier\DeliveryTrackingResource;
use App\Repositories\Contracts\CourierRepositoryInterface;
use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\DeliveryTracking;
use App\Models\CourierWithdrawal;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CourierController extends Controller
{
    use ApiResponse;

    protected $courierRepository;

    public function __construct(CourierRepositoryInterface $courierRepository)
    {
        $this->courierRepository = $courierRepository;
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

            $perPage = $request->get('per_page', 15);
            $orders = $this->courierRepository->getPaginatedOrdersByCourier($courier->id, $filters, $perPage);

            $resourceCollection = CourierOrderResource::collection($orders->items());

            return $this->paginatedResponse(
                $resourceCollection,
                'Daftar pesanan berhasil diambil'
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

                return $this->resourceResponse(
                    new DeliveryTrackingResource($tracking),
                    'Status pengiriman berhasil diupdate',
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

            // Check if balance is sufficient
            if (!$wallet->hasSufficientBalance($request->amount)) {
                return $this->errorResponse(
                    'Saldo tidak mencukupi',
                    400,
                    [
                        'current_balance' => (float) $wallet->balance,
                        'requested_amount' => (float) $request->amount,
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
                'Riwayat penarikan berhasil diambil'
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
     * Set courier availability status
     * PUT /api/courier/set-availability
     */
    public function setAvailability(SetAvailabilityRequest $request): JsonResponse
    {
        try {
            $courier = $this->getCourier();

            if (!$courier) {
                return $this->notFoundResponse('Data kurir tidak ditemukan');
            }

            $courier->is_available = $request->is_available;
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
}
