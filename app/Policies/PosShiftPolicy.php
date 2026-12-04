<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PosShift;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

/**
 * Shift dibuka dan ditutup kasir dari layar kasir; resource ini hanya untuk pengelola
 * melihat riwayat dan menutup paksa shift yang terlupa.
 */
class PosShiftPolicy
{
    use HandlesAuthorization;

    public const FORCE_CLOSE_PERMISSION = 'ForceClose:PosShift';

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:PosShift');
    }

    public function view(AuthUser $authUser, PosShift $posShift): bool
    {
        return $authUser->can('View:PosShift');
    }

    public function forceClose(AuthUser $authUser, PosShift $posShift): bool
    {
        return $posShift->isOpen() && $authUser->can(self::FORCE_CLOSE_PERMISSION);
    }
}
