<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Member;
use App\Models\MemberAddress;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface MemberAddressRepositoryInterface
{
    /**
     * @param  array{status?: string|null}  $filters
     */
    public function paginateByMember(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findByMember(int $memberId, int $addressId, bool $lockForUpdate = false): ?MemberAddress;

    public function lockMember(int $memberId): Member;

    public function unsetPrimary(int $memberId, ?int $exceptAddressId = null): void;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createForMember(int $memberId, array $data): MemberAddress;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(MemberAddress $address, array $data): MemberAddress;

    public function hasActiveOrders(MemberAddress $address): bool;

    public function delete(MemberAddress $address): void;
}
