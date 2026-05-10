<?php

namespace App\Support;

use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

final class SafePermission
{
    /**
     * Mengembalikan true jika pengguna punya salah satu izin. Nama izin yang belum
     * terdaftar di database tidak menyebabkan exception (penting untuk Shield custom permissions).
     *
     * @param  array<int, string>  $permissionNames
     */
    public static function userCanAny(User $user, array $permissionNames): bool
    {
        foreach ($permissionNames as $name) {
            try {
                if ($user->can($name)) {
                    return true;
                }
            } catch (PermissionDoesNotExist) {
                continue;
            }
        }

        return false;
    }
}
