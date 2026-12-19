<?php

namespace App\Services;

final class UserStatusBatchResult
{
    public int $changed = 0;

    /** Dilewati: pengguna tidak berwenang atas akun tersebut. */
    public int $forbidden = 0;

    /** Dilewati: status akun sekarang tidak boleh berpindah ke status tujuan. */
    public int $invalid = 0;

    public int $emailSent = 0;

    public int $emailFailed = 0;

    public function skipped(): int
    {
        return $this->forbidden + $this->invalid;
    }
}
