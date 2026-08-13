<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Member;
use App\Models\MemberAddress;
use App\Repositories\Contracts\MemberAddressRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MemberAddressRepository implements MemberAddressRepositoryInterface
{
    private const GEOGRAPHY_RELATION = 'village.district.regency.province';

    public function paginateByMember(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = MemberAddress::query()
            ->with(self::GEOGRAPHY_RELATION)
            ->where('member_id', $memberId)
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

    public function findByMember(int $memberId, int $addressId, bool $lockForUpdate = false): ?MemberAddress
    {
        $query = MemberAddress::query()
            ->with(self::GEOGRAPHY_RELATION)
            ->where('member_id', $memberId)
            ->whereKey($addressId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function lockMember(int $memberId): Member
    {
        return Member::query()->lockForUpdate()->findOrFail($memberId);
    }

    public function unsetPrimary(int $memberId, ?int $exceptAddressId = null): void
    {
        MemberAddress::query()
            ->where('member_id', $memberId)
            ->where('is_primary', true)
            ->when($exceptAddressId !== null, fn ($query) => $query->whereKeyNot($exceptAddressId))
            ->update(['is_primary' => false]);
    }

    public function createForMember(int $memberId, array $data): MemberAddress
    {
        $address = MemberAddress::query()->create([
            'member_id' => $memberId,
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
