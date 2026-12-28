<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Support\Facades\DB;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Dua orang yang mengubah barang yang sama pada saat yang sama: database menolak salah satunya, dan pengulangannya
 * hampir selalu berhasil.
 */
final class ConcurrentUpdate
{
    /** Untuk `DB::transaction(..., attempts)`. Tidak berpengaruh di dalam transaksi lain. */
    public const ATTEMPTS = 3;

    /**
     * Pesan untuk pengguna. Kesalahan database juga turunan RuntimeException, tetapi isinya teknis: dicatat di log
     * dan diganti kalimat biasa.
     */
    public static function messageFor(RuntimeException $e): string
    {
        if (! $e instanceof PDOException && ! $e instanceof RecordsNotFoundException) {
            return $e->getMessage();
        }

        report($e);

        return (new ConcurrencyErrorDetector)->causedByConcurrencyError($e)
            ? 'Datanya sedang diubah orang lain pada saat yang sama. Coba lagi.'
            : 'Ada gangguan di aplikasi. Coba lagi; bila tetap gagal, hubungi admin.';
    }

    /**
     * Panggil lebih dulu di setiap `catch` yang sengaja meneruskan pekerjaan setelah gagal.
     *
     * Saat tabrakan, database membatalkan seluruh transaksi, termasuk transaksi luarnya. Bila galatnya ditelan,
     * perubahan sebelumnya hilang sedangkan perubahan sesudahnya tetap tersimpan.
     */
    public static function rethrowInsideTransaction(Throwable $e): void
    {
        if (DB::transactionLevel() > 0 && (new ConcurrencyErrorDetector)->causedByConcurrencyError($e)) {
            throw $e;
        }
    }
}
