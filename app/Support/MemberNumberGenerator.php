<?php

namespace App\Support;

use App\Models\Cooperative;
use App\Models\Member;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Nomor anggota 12 digit numerik, dipakai juga sebagai customerNo VA BTN (VA = 9 + kode institusi + nomor anggota).
 * Cakupan aplikasi hanya Kabupaten Tangerang, sehingga kecamatan + desa sudah unik.
 *
 * - Koperasi dengan desa : {KEC2}{DESA4}{YY}{SEQ4}  contoh 272003260111 (Solear, Desa Cikuya, 2026, ke-111)
 * - Koperasi tanpa desa  : 9{COOP5}{YY}{SEQ4}       contoh 900123260005
 *
 * Kode kecamatan 01–29 sehingga format desa selalu diawali 0/1/2, format tanpa desa diawali 9,
 * dan tidak pernah bertabrakan dengan VA dinamis (diawali 8).
 */
final class MemberNumberGenerator
{
    public const LENGTH = 12;

    public const NO_VILLAGE_PREFIX = '9';

    private const MAX_SEQUENCE = 9999;

    private const MAX_COOPERATIVE_ID = 99999;

    public static function generate(int $cooperativeId, ?CarbonInterface $joinDate = null): string
    {
        $cooperative = Cooperative::query()
            ->with('village')
            ->find($cooperativeId);

        if (! $cooperative) {
            throw new \InvalidArgumentException("Cooperative dengan ID {$cooperativeId} tidak ditemukan");
        }

        $yearSuffix = self::yearSuffix($joinDate);
        $prefix = self::buildPrefix($cooperative, $yearSuffix);
        $sequence = self::nextSequence($prefix, self::legacyPrefixes($cooperative, $yearSuffix));

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public static function yearSuffix(?CarbonInterface $joinDate = null): string
    {
        $date = $joinDate ?? now();

        return $date->format('y');
    }

    public static function buildPrefix(Cooperative $cooperative, string $yearSuffix): string
    {
        $districtVillageCode = self::districtVillageCode($cooperative);

        if ($districtVillageCode !== null) {
            return $districtVillageCode.$yearSuffix;
        }

        if ($cooperative->id > self::MAX_COOPERATIVE_ID) {
            throw new \OverflowException("ID koperasi {$cooperative->id} melebihi 5 digit untuk nomor anggota");
        }

        return self::NO_VILLAGE_PREFIX.str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT).$yearSuffix;
    }

    /**
     * Prefix format lama (KMP./KOP. bertitik) yang setara, agar urutan tidak bentrok selama data lama belum dikonversi.
     *
     * @return list<string>
     */
    public static function legacyPrefixes(Cooperative $cooperative, string $yearSuffix): array
    {
        $cooperativePart = str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT);
        $prefixes = [
            "KMP.{$cooperativePart}.{$yearSuffix}.",
            "KOP.{$cooperativePart}.{$yearSuffix}.",
        ];

        $districtVillageCode = self::districtVillageCode($cooperative);

        if ($districtVillageCode !== null) {
            $prefixes[] = sprintf(
                'KMP.%s.%s.%s.',
                substr($districtVillageCode, 0, 2),
                substr($districtVillageCode, 2, 4),
                $yearSuffix,
            );
        }

        return $prefixes;
    }

    /**
     * Urutan dihitung per prefix lintas koperasi (dua koperasi di desa yang sama berbagi urutan).
     *
     * @param  list<string>  $legacyPrefixes
     */
    public static function nextSequence(string $prefix, array $legacyPrefixes = []): int
    {
        $lastSequence = 0;

        foreach ([$prefix, ...$legacyPrefixes] as $candidatePrefix) {
            $lastMemberNumber = Member::withTrashed()
                ->where('member_number', 'like', $candidatePrefix.'%')
                ->orderByDesc('member_number')
                ->lockForUpdate()
                ->value('member_number');

            if ($lastMemberNumber !== null && preg_match('/(\d{4})$/', (string) $lastMemberNumber, $matches)) {
                $lastSequence = max($lastSequence, (int) $matches[1]);
            }
        }

        $sequence = $lastSequence + 1;

        if ($sequence > self::MAX_SEQUENCE) {
            throw new \OverflowException("Maximum member number reached for prefix {$prefix}");
        }

        return $sequence;
    }

    public static function isValid(?string $memberNumber): bool
    {
        return $memberNumber !== null
            && preg_match('/^(?:(?:0[1-9]|[12]\d)\d{10}|'.self::NO_VILLAGE_PREFIX.'\d{11})$/', $memberNumber) === 1;
    }

    public static function parseJoinDate(mixed $joinDate): ?CarbonInterface
    {
        if ($joinDate === null) {
            return null;
        }

        if ($joinDate instanceof CarbonInterface) {
            return $joinDate;
        }

        return Carbon::parse($joinDate);
    }

    /**
     * 6 digit terakhir kode desa Kemendagri (KEC2 + DESA4), null jika koperasi tanpa desa atau kode tidak valid.
     */
    private static function districtVillageCode(Cooperative $cooperative): ?string
    {
        $villageCode = (string) ($cooperative->village?->code ?? '');

        if (! preg_match('/^\d{10}$/', $villageCode)) {
            return null;
        }

        return substr($villageCode, -6);
    }
}
