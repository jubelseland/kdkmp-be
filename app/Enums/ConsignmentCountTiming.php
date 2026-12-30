<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonInterface;

/** Sudah waktunya dihitung atau belum, supaya petugas tidak perlu memilih alasan menghitung. */
enum ConsignmentCountTiming: string
{
    /** Periodenya sudah berakhir. */
    case Due = 'due';

    /** Makanan basah yang masuk hari ini: dihitung saat toko tutup. */
    case AtClosing = 'closing';

    /** Periodenya masih berjalan. */
    case Later = 'later';

    public static function for(ConsignmentCategory $category, ?CarbonInterface $dueDate): self
    {
        return match (true) {
            $dueDate === null || $dueDate->gt(today()) => self::Later,
            $category->isCountedDaily() && $dueDate->isToday() => self::AtClosing,
            default => self::Due,
        };
    }
}
