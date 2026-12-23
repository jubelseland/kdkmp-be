<?php

namespace App\Policies;

use App\Models\User;
use App\Services\UserStatusService;
use App\Support\UserDirectory;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;
use STS\FilamentImpersonate\Facades\Impersonation;

class UserPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        if (Impersonation::isImpersonating()) {
            return true;
        }

        return $authUser instanceof User && UserDirectory::canOpen($authUser);
    }

    public function view(AuthUser $authUser, ?User $user = null): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($user instanceof User) {
            return UserDirectory::canManage($authUser, $user);
        }

        return UserDirectory::canOpen($authUser);
    }

    public function update(AuthUser $authUser, ?User $user = null): bool
    {
        if (! $authUser instanceof User || ! UserDirectory::canMutate($authUser)) {
            return false;
        }

        if ($user instanceof User) {
            return UserDirectory::canManage($authUser, $user);
        }

        return true;
    }

    /**
     * Gate::before meloloskan Ops di sini; aturan lengkapnya (termasuk larangan mengubah akun sendiri)
     * tetap dipaksakan UserStatusService saat aksinya dijalankan.
     */
    public function approve(AuthUser $authUser, User $user): bool
    {
        return $authUser instanceof User && app(UserStatusService::class)->canApprove($authUser, $user);
    }

    public function reject(AuthUser $authUser, User $user): bool
    {
        return $authUser instanceof User && app(UserStatusService::class)->canReject($authUser, $user);
    }

    public function delete(AuthUser $authUser, ?User $user = null): bool
    {
        if ($user instanceof User && $authUser instanceof User && $authUser->is($user)) {
            return false;
        }

        return $this->update($authUser, $user);
    }

    public function restore(AuthUser $authUser, User $user): bool
    {
        return $this->update($authUser, $user);
    }

    public function forceDelete(AuthUser $authUser, User $user): bool
    {
        return $this->delete($authUser, $user);
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser instanceof User && UserDirectory::canMutate($authUser);
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser instanceof User && UserDirectory::canMutate($authUser);
    }

    public function replicate(AuthUser $authUser): bool
    {
        return false;
    }

    public function reorder(AuthUser $authUser): bool
    {
        return false;
    }
}
