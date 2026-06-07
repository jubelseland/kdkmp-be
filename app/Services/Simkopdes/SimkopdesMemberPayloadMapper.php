<?php

namespace App\Services\Simkopdes;

use App\Models\Cooperative;
use App\Models\Member;
use Illuminate\Support\Collection;

final class SimkopdesMemberPayloadMapper
{
    /**
     * PDF §8 — bulk initial activation payload (plaintext before encrypt).
     *
     * @param  Collection<int, Member>|iterable<int, Member>  $members
     * @return array{nikop: string, anggota: list<array<string, mixed>>}
     */
    public function initialActivation(Cooperative $cooperative, iterable $members): array
    {
        $anggota = [];

        foreach ($members as $member) {
            if (! $member instanceof Member) {
                continue;
            }

            $row = $this->member($member);
            if ($row === null) {
                continue;
            }

            $anggota[] = $row;
        }

        return [
            'nikop' => (string) $cooperative->nik,
            'anggota' => $anggota,
        ];
    }

    /**
     * PDF §8 — single member row inside bulk `anggota[]` (no nikop on item).
     *
     * `niak` selalu null sesuai dokumentasi SIMKOPDES (bukan nomor anggota lokal).
     *
     * @return array<string, mixed>|null
     */
    public function member(Member $member): ?array
    {
        $nik = trim((string) $member->nik);
        if ($nik === '') {
            return null;
        }

        $member->loadMissing('user');

        return [
            'nama' => (string) $member->full_name,
            'jenis_kelamin' => $this->mapGender((string) $member->gender),
            'jabatan' => 'ANGGOTA',
            'posisi' => 'ANGGOTA',
            'niak' => null,
            'nik' => $nik,
            'phone' => $this->stringOrNull($member->phone),
            'email' => $this->stringOrNull($member->user?->email),
        ];
    }

    private function mapGender(string $gender): string
    {
        return match (strtolower($gender)) {
            'female', 'perempuan', 'p' => 'PEREMPUAN',
            default => 'LAKI-LAKI',
        };
    }

    private function stringOrNull(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
