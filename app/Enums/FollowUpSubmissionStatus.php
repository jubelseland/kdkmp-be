<?php

namespace App\Enums;

/**
 * Status pengajuan bukti tindak lanjut dari koperasi.
 * Diverifikasi dinas: diterima → rekomendasi Selesai; ditolak → koperasi unggah ulang.
 */
enum FollowUpSubmissionStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu verifikasi',
            self::Accepted => 'Diterima',
            self::Rejected => 'Ditolak',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Accepted => 'success',
            self::Rejected => 'danger',
        };
    }
}
