<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Member;
use App\Models\MemberResignation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface MemberResignationRepositoryInterface
{
    /**
     * @param  array{status?: string|null}  $filters
     */
    public function paginateByMember(int $memberId, array $filters = [], int $perPage = 15): LengthAwarePaginator;

    public function findByMember(int $memberId, int $resignationId, bool $withMember = false): ?MemberResignation;

    public function findPendingByMember(int $memberId, int $resignationId, bool $lockForUpdate = false): ?MemberResignation;

    public function hasPending(int $memberId): bool;

    public function lockMember(int $memberId): Member;

    /**
     * @param  array<string, mixed>  $data
     */
    public function createForMember(Member $member, array $data): MemberResignation;

    public function delete(MemberResignation $resignation): void;
}
