<?php

namespace App\Data;

use App\Models\Member;

readonly class MemberStoreResult
{
    /**
     * @param  bool  $activated  anggota langsung diaktifkan (nomor anggota dan rekening simpanan dibuat)
     * @param  string|null  $activationIssue  alasan anggota tetap menunggu persetujuan, bila aktivasi diminta tetapi gagal
     */
    public function __construct(
        public Member $member,
        public bool $restored,
        public bool $activated = false,
        public ?string $activationIssue = null,
    ) {}
}
