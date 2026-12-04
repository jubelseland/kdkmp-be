<?php

namespace App\Services;

use App\Models\Member;
use App\Models\SavingType;
use Throwable;

/**
 * Mengaktifkan anggota (nomor anggota, rekening simpanan, tagihan Simpanan Pokok) dengan
 * syarat yang sama seperti aksi Setujui: jenis simpanan Pokok, Wajib, dan Sukarela harus ada.
 */
class MemberActivationService
{
    /**
     * @var array<string, string>
     */
    public const REQUIRED_SAVING_TYPES = [
        'pokok' => 'Simpanan Pokok',
        'wajib' => 'Simpanan Wajib',
        'sukarela' => 'Simpanan Sukarela',
    ];

    /**
     * Alasan anggota belum bisa diaktifkan, atau null bila syaratnya terpenuhi.
     */
    public function blockingReason(int $cooperativeId): ?string
    {
        $activeSavingTypes = SavingType::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->get();

        if ($activeSavingTypes->isEmpty()) {
            return 'Belum ada jenis simpanan yang dibuat untuk koperasi ini. Silakan buat jenis simpanan terlebih dahulu (Simpanan Pokok, Wajib, dan Sukarela) sebelum menyetujui anggota.';
        }

        $missing = collect(self::REQUIRED_SAVING_TYPES)
            ->reject(fn (string $label, string $keyword): bool => $activeSavingTypes->contains(
                fn (SavingType $type): bool => stripos($type->name, $keyword) !== false,
            ))
            ->values();

        if ($missing->isNotEmpty()) {
            return "Jenis simpanan berikut belum dikonfigurasi: {$missing->implode(', ')}. Silakan buat jenis simpanan tersebut terlebih dahulu.";
        }

        return null;
    }

    /**
     * Aktifkan anggota. Bila syarat belum terpenuhi atau terjadi galat, anggota dibiarkan menunggu
     * persetujuan dan alasannya dikembalikan.
     *
     * @return string|null alasan gagal, atau null bila berhasil diaktifkan
     */
    public function activate(Member $member, ?int $approvedBy = null): ?string
    {
        $reason = $this->blockingReason((int) $member->cooperative_id);

        if ($reason !== null) {
            return $reason;
        }

        try {
            $member->approve($approvedBy);
        } catch (Throwable $exception) {
            report($exception);

            return $exception->getMessage();
        }

        return null;
    }
}
