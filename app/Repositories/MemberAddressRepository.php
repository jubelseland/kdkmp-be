<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\MemberAddress;
use App\Models\User;
use App\Repositories\Contracts\MemberAddressRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MemberAddressRepository implements MemberAddressRepositoryInterface
{
    private const GEOGRAPHY_RELATION = 'village.district.regency.province';

    public function paginateByBuyer(User $buyer, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = MemberAddress::query()
            ->with(self::GEOGRAPHY_RELATION)
            ->ownedBy($buyer)
            ->orderByDesc('is_primary')
            ->orderByDesc('is_active')
            ->orderByDesc('created_at');

        $status = $filters['status'] ?? null;
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        return $query->paginate($perPage);
    }

    public function findByBuyer(User $buyer, int $addressId, bool $lockForUpdate = false): ?MemberAddress
    {
        $query = MemberAddress::query()
            ->with(self::GEOGRAPHY_RELATION)
            ->ownedBy($buyer)
            ->whereKey($addressId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function lockBuyer(User $buyer): User
    {
        return User::query()->lockForUpdate()->findOrFail($buyer->id);
    }

    public function unsetPrimary(User $buyer, ?int $exceptAddressId = null): void
    {
        MemberAddress::query()
            ->ownedBy($buyer)
            ->where('is_primary', true)
            ->when($exceptAddressId !== null, fn ($query) => $query->whereKeyNot($exceptAddressId))
            ->update(['is_primary' => false]);
    }

    public function createForBuyer(User $buyer, array $data): MemberAddress
    {
        $address = MemberAddress::query()->create([
            'user_id' => $buyer->id,
            'member_id' => $buyer->member?->id,
            ...$data,
        ]);

        return $address->load(self::GEOGRAPHY_RELATION);
    }

    public function update(MemberAddress $address, array $data): MemberAddress
    {
        $address->update($data);

        return $address->refresh()->load(self::GEOGRAPHY_RELATION);
    }

    public function hasActiveOrders(MemberAddress $address): bool
    {
        return $address->orders()
            ->whereIn('status', ['pending', 'confirmed', 'processed', 'on_delivery'])
            ->exists();
    }

    public function delete(MemberAddress $address): void
    {
        $address->delete();
    }
}
