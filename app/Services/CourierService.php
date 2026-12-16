<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\CourierOperationException;
use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\CourierWithdrawal;
use App\Models\DeliveryTracking;
use App\Models\Order;
use App\Models\User;
use App\Repositories\Contracts\CourierRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class CourierService
{
    public function __construct(
        private readonly CourierRepositoryInterface $courierRepository,
        private readonly FirebaseService $firebase,
    ) {}

    public function toggleAvailability(Courier $courier): Courier
    {
        $courier->is_available = ! $courier->is_available;
        $courier->save();

        return $courier;
    }

    /**
     * @param  array{status: string, latitude?: float|null, longitude?: float|null, notes?: string|null}  $data
     */
    public function updateDeliveryStatus(
        Courier $courier,
        Order $order,
        array $data,
        ?UploadedFile $photo = null,
    ): DeliveryTracking {
        return DB::transaction(function () use ($courier, $order, $data, $photo): DeliveryTracking {
            // Dibaca ulang dengan kunci: pesanan bisa saja dibatalkan setelah diambil controller.
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($order->status, ['processed', 'on_delivery'], true)) {
                throw CourierOperationException::orderNotDeliverable();
            }

            $photoPath = $photo?->store('delivery_tracking', 's3');
            $notes = $data['notes'] ?? DeliveryTracking::getDefaultNotesForStatus($data['status']);

            $tracking = DeliveryTracking::query()->create([
                'order_id' => $order->id,
                'courier_id' => $courier->id,
                'status' => $data['status'],
                'notes' => $notes,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'photo' => $photoPath,
            ]);

            if ($data['status'] === DeliveryTracking::STATUS_DELIVERED) {
                $order->update(['status' => 'delivered']);
            }

            return $tracking;
        });
    }

    /**
     * @param  array{amount: float|int|string, courier_bank_id: int, notes?: string|null}  $data
     */
    public function requestWithdrawal(Courier $courier, array $data): CourierWithdrawal
    {
        return DB::transaction(function () use ($courier, $data): CourierWithdrawal {
            $wallet = $courier->getOrCreateWallet();
            $wallet = $wallet->newQuery()->lockForUpdate()->findOrFail($wallet->id);

            if (! $wallet->hasSufficientAvailableBalance((float) $data['amount'])) {
                throw CourierOperationException::insufficientBalance([
                    'current_balance' => (int) $wallet->balance,
                    'pending_withdrawals' => (int) $wallet->getPendingWithdrawalsTotal(),
                    'available_balance' => (int) $wallet->getAvailableBalance(),
                    'requested_amount' => (int) $data['amount'],
                ]);
            }

            $bankAccount = $this->courierRepository->findBankAccountByIdAndCourier(
                (int) $data['courier_bank_id'],
                (int) $courier->id,
            );

            if (! $bankAccount) {
                throw CourierOperationException::bankAccountNotFound();
            }

            $withdrawal = CourierWithdrawal::query()->create([
                'cooperative_id' => $courier->cooperative_id,
                'courier_id' => $courier->id,
                'courier_bank_id' => $bankAccount->id,
                'amount' => $data['amount'],
                'notes' => $data['notes'] ?? null,
                'status' => 'requested',
                'request_date' => now(),
            ]);

            $withdrawal->load('courierBank');

            return $withdrawal;
        });
    }

    /**
     * @param  array{bank_name: string, account_number: string, account_holder_name: string, is_primary?: bool|null}  $data
     */
    public function addBankAccount(Courier $courier, array $data): CourierBankAccount
    {
        return DB::transaction(function () use ($courier, $data): CourierBankAccount {
            $duplicate = $this->courierRepository->findDuplicateBankAccount(
                (int) $courier->id,
                $data['bank_name'],
                $data['account_number'],
            );

            if ($duplicate) {
                throw CourierOperationException::unprocessable(
                    'Rekening bank dengan nomor tersebut sudah terdaftar',
                    'courier.bank_account_duplicate',
                );
            }

            $bankAccount = CourierBankAccount::query()->create([
                'courier_id' => $courier->id,
                'bank_name' => $data['bank_name'],
                'account_number' => $data['account_number'],
                'account_holder_name' => $data['account_holder_name'],
                'is_primary' => (bool) ($data['is_primary'] ?? false),
            ]);

            $totalAccounts = $this->courierRepository->getBankAccountsByCourier((int) $courier->id)->count();
            if ($bankAccount->is_primary || $totalAccounts === 1) {
                $bankAccount->setPrimary();
            }

            return $bankAccount->fresh();
        });
    }

    /**
     * @param  array{bank_name?: string, account_number?: string, account_holder_name?: string, is_primary?: bool|null}  $data
     */
    public function updateBankAccount(Courier $courier, CourierBankAccount $bankAccount, array $data): CourierBankAccount
    {
        return DB::transaction(function () use ($courier, $bankAccount, $data): CourierBankAccount {
            $changesDestination = collect(['bank_name', 'account_number', 'account_holder_name'])
                ->contains(fn (string $field): bool => isset($data[$field]) && $data[$field] !== $bankAccount->{$field});

            if ($changesDestination) {
                if ($this->courierRepository->isBankAccountUsedInWithdrawal((int) $bankAccount->id)) {
                    throw CourierOperationException::badRequest(
                        'Data rekening tidak dapat diubah karena rekening sudah digunakan untuk penarikan',
                        'courier.bank_account_locked',
                    );
                }
            }

            $accountNumber = $data['account_number'] ?? $bankAccount->account_number;
            $bankName = $data['bank_name'] ?? $bankAccount->bank_name;

            $duplicate = $this->courierRepository->findDuplicateBankAccount(
                (int) $courier->id,
                $bankName,
                $accountNumber,
                (int) $bankAccount->id,
            );

            if ($duplicate) {
                throw CourierOperationException::unprocessable(
                    'Rekening bank dengan nomor tersebut sudah terdaftar',
                    'courier.bank_account_duplicate',
                );
            }

            $bankAccount->update(array_filter([
                'bank_name' => $data['bank_name'] ?? null,
                'account_number' => $data['account_number'] ?? null,
                'account_holder_name' => $data['account_holder_name'] ?? null,
                'is_primary' => array_key_exists('is_primary', $data) ? (bool) $data['is_primary'] : null,
            ], fn ($value) => $value !== null));

            if (! empty($data['is_primary'])) {
                $bankAccount->setPrimary();
            }

            return $bankAccount->fresh();
        });
    }

    public function setPrimaryBankAccount(CourierBankAccount $bankAccount): void
    {
        $bankAccount->setPrimary();
    }

    public function deleteBankAccount(Courier $courier, CourierBankAccount $bankAccount): void
    {
        DB::transaction(function () use ($courier, $bankAccount): void {
            if ($this->courierRepository->isBankAccountUsedInWithdrawal((int) $bankAccount->id)) {
                throw CourierOperationException::badRequest(
                    'Rekening bank tidak dapat dihapus karena sudah digunakan untuk penarikan',
                    'courier.bank_account_in_use',
                );
            }

            $wasPrimary = $bankAccount->is_primary;
            $bankAccount->delete();

            if ($wasPrimary) {
                $newPrimary = $this->courierRepository->getBankAccountsByCourier((int) $courier->id)->first();
                $newPrimary?->setPrimary();
            }
        });
    }

    /**
     * @param  array{fcm_token: string, device_type: string}  $data
     */
    public function updateFcmToken(Courier $courier, array $data): void
    {
        $courier->update([
            'fcm_token' => $data['fcm_token'],
            'device_type' => $data['device_type'],
        ]);
    }

    /**
     * Kirim notifikasi order baru ke kurir (tidak mengubah assignment order).
     */
    public function notifyCourierNewOrder(User $requester, int $orderId, int $courierUserId): void
    {
        $courier = $this->courierRepository->findByUserId($courierUserId);
        $order = Order::query()->find($orderId);

        // Hanya kurir yang ditugaskan atau pengurus koperasinya.
        if (! $order
            || ($courier && (int) $order->courier_id !== (int) $courier->id)
            || ! ($requester->id === $courierUserId || $requester->managesCooperative((int) $order->cooperative_id))
        ) {
            throw CourierOperationException::orderNotFound();
        }

        if (! $courier || blank($courier->fcm_token)) {
            throw CourierOperationException::fcmTokenNotFound();
        }

        $this->firebase->sendNotification(
            $courier->fcm_token,
            'Order Baru',
            'Ada order baru untuk kamu',
            [
                'order_id' => (string) $orderId,
                'type' => 'NEW_ORDER',
            ],
        );
    }
}
