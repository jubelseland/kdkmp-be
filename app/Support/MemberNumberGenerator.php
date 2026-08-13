<?php

namespace App\Support;

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class MemberNumberGenerator
{
    private const MAX_SEQUENCE = 9999;

    /**
     * KDKMP (dengan desa): KMP.{KEC2}.{DESA4}.{YY}.{SEQ4}
     * KDKMP (tanpa desa): KMP.{COOP5}.{YY}.{SEQ4}
     * Umum: KOP.{COOP5}.{YY}.{SEQ4}
     */
    public static function generate(int $cooperativeId, ?CarbonInterface $joinDate = null): string
    {
        $cooperative = Cooperative::query()
            ->with('village.district')
            ->find($cooperativeId);

        if (! $cooperative) {
            throw new \InvalidArgumentException("Cooperative dengan ID {$cooperativeId} tidak ditemukan");
        }

        $yearSuffix = self::yearSuffix($joinDate);
        $prefix = self::buildPrefix($cooperative, $yearSuffix);
        $sequence = self::nextSequence($cooperativeId, $prefix);

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    public static function yearSuffix(?CarbonInterface $joinDate = null): string
    {
        $date = $joinDate ?? now();

        return $date->format('y');
    }

    public static function buildPrefix(Cooperative $cooperative, string $yearSuffix): string
    {
        if ($cooperative->type === CooperativeType::Umum) {
            return sprintf(
                'KOP.%s.%s.',
                str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT),
                $yearSuffix,
            );
        }

        if ($cooperative->village !== null && filled($cooperative->village->code)) {
            $districtCode = (string) ($cooperative->village->district?->code ?? '');

            return sprintf(
                'KMP.%s.%s.%s.',
                substr($districtCode, -2),
                substr((string) $cooperative->village->code, -4),
                $yearSuffix,
            );
        }

        return sprintf(
            'KMP.%s.%s.',
            str_pad((string) $cooperative->id, 5, '0', STR_PAD_LEFT),
            $yearSuffix,
        );
    }

    public static function nextSequence(int $cooperativeId, string $prefix): int
    {
        $lastMember = Member::withTrashed()
            ->where('cooperative_id', $cooperativeId)
            ->where('member_number', 'like', $prefix.'%')
            ->whereNotNull('member_number')
            ->orderByDesc('member_number')
            ->lockForUpdate()
            ->first();

        $sequence = 1;

        if ($lastMember !== null && preg_match('/\.(\d{4})$/', (string) $lastMember->member_number, $matches)) {
            $sequence = (int) $matches[1] + 1;
        }

        if ($sequence > self::MAX_SEQUENCE) {
            throw new \OverflowException("Maximum member number reached for prefix {$prefix}");
        }

        return $sequence;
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
}
