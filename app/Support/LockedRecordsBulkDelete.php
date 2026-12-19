<?php

namespace App\Support;

use Closure;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Hapus massal yang melewati record terkunci (isDeletionLocked) tanpa membatalkan sisanya.
 * Dipakai di sini karena bypass super admin pada Gate melewati policy per record.
 */
final class LockedRecordsBulkDelete
{
    public static function using(bool $force = false): Closure
    {
        return function (Collection $records) use ($force): void {
            $skipped = 0;

            foreach ($records as $record) {
                /** @var Model&object{isDeletionLocked: callable} $record */
                if ($record->isDeletionLocked()) {
                    $skipped++;

                    continue;
                }

                $force ? $record->forceDelete() : $record->delete();
            }

            if ($skipped > 0) {
                Notification::make()
                    ->title("{$skipped} data tidak dihapus")
                    ->body('Data yang sudah dipakai (pinjaman berjalan, pembayaran terkonfirmasi, atau jenis pinjaman yang pernah dipakai) tidak dapat dihapus; nonaktifkan bila perlu.')
                    ->warning()
                    ->send();
            }
        };
    }
}
