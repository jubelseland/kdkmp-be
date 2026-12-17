<?php

namespace App\Traits;

/**
 * Membatalkan penghapusan data yang sudah memengaruhi uang anggota.
 * Dipasang di model agar berlaku juga untuk superadmin dan aksi massal.
 */
trait GuardsFinancialDeletion
{
    public static function bootGuardsFinancialDeletion(): void
    {
        static::deleting(fn (self $model): ?bool => $model->isDeletionLocked($model->isForceDeleting()) ? false : null);
    }

    abstract public function isDeletionLocked(bool $forceDelete = false): bool;
}
