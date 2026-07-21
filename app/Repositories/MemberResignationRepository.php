<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Member;
use App\Models\MemberResignation;
use App\Repositories\Contracts\MemberResignationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MemberResignationRepository implements MemberResignationRepositoryInterface
{
    public function paginateByMember(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = MemberResignation::query()
            ->with(['approvedBy'])
            ->where('member_id', $memberId)
            ->orderByDesc('created_at');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->paginate($perPage);
    }

    public function findByMember(int $memberId, int $resignationId, bool $withMember = false): ?MemberResignation
    {
        $relations = ['approvedBy'];
        if ($withMember) {
            $relations[] = 'member';
        }

        return MemberResignation::query()
            ->with($relations)
            ->where('member_id', $memberId)
            ->whereKey($resignationId)
            ->first();
    }

    public function findPendingByMember(int $memberId, int $resignationId, bool $lockForUpdate = false): ?MemberResignation
    {
        $query = MemberResignation::query()
            ->where('member_id', $memberId)
            ->where('status', 'pending')
            ->whereKey($resignationId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function hasPending(int $memberId): bool
    {
        return MemberResignation::query()
            ->where('member_id', $memberId)
            ->where('status', 'pending')
            ->exists();
    }

    public function lockMember(int $memberId): Member
    {
        return Member::query()->lockForUpdate()->findOrFail($memberId);
    }

    public function createForMember(Member $member, array $data): MemberResignation
    {
        return MemberResignation::query()->create([
            'cooperative_id' => $member->cooperative_id,
            'member_id' => $member->id,
            'reason' => $data['reason'],
            'status' => 'pending',
            'request_date' => now()->toDateString(),
        ]);
    }

    public function delete(MemberResignation $resignation): void
    {
        $resignation->delete();
    }
}
