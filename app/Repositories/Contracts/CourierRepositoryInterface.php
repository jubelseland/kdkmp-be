<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\CourierEducationContent;
use App\Models\CourierWallet;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface CourierRepositoryInterface
{
    public function findByUserId(int $userId): ?Courier;

    /**
     * @param  array{status?: string|null, payment_method_type?: string|null, from_date?: string|null, to_date?: string|null}  $filters
     */
    public function getPaginatedOrdersByCourier(int $courierId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findOrderByIdAndCourier(int $orderId, int $courierId): ?Order;

    /**
     * @param  array{type?: string|null, reference_type?: string|null, start_date?: string|null, end_date?: string|null}  $filters
     */
    public function getPaginatedWalletTransactions(CourierWallet $wallet, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    /**
     * @param  array{status?: string|null}  $filters
     */
    public function getPaginatedWithdrawalsByCourier(int $courierId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function getBankAccountsByCourier(int $courierId): Collection;

    public function findBankAccountByIdAndCourier(int $bankAccountId, int $courierId): ?CourierBankAccount;

    public function isBankAccountUsedInWithdrawal(int $bankAccountId): bool;

    public function findDuplicateBankAccount(
        int $courierId,
        string $bankName,
        string $accountNumber,
        ?int $exceptId = null,
    ): ?CourierBankAccount;

    /**
     * Konten edukasi bersifat global (dikelola pembina di panel dinas), berlaku untuk semua kurir.
     *
     * @param  array{search?: string|null}  $filters
     */
    public function getPaginatedEducationContents(array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findPublishedEducationContent(int $contentId): ?CourierEducationContent;

    /**
     * @return array<string, mixed>
     */
    public function getCourierStatistics(int $courierId): array;
}
