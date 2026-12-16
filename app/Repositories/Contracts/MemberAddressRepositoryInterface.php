<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\MemberAddress;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface MemberAddressRepositoryInterface
{
    /**
     * @param  array{status?: string|null}  $filters
     */
    public function paginateByBuyer(User $buyer, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findByBuyer(User $buyer, int $addressId, bool $lockForUpdate = false): ?MemberAddress;

    public function lockBuyer(User $buyer): User;

    public function unsetPrimary(User $buyer, ?int $exceptAddressId = null): void;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createForBuyer(User $buyer, array $data): MemberAddress;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(MemberAddress $address, array $data): MemberAddress;

    public function hasActiveOrders(MemberAddress $address): bool;

    public function delete(MemberAddress $address): void;
}
