<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Cooperative;
use App\Models\Member;
use Illuminate\Support\Facades\Cache;

final class LandingStats
{
    /**
     * @return list<array{value: int, label: string, formatted: string}>
     */
    public static function forHero(): array
    {
        return Cache::remember('landing.hero_stats', now()->addMinutes(5), function (): array {
            $byGender = Member::query()
                ->where('membership_status', 'active')
                ->selectRaw('gender, COUNT(*) as total')
                ->groupBy('gender')
                ->pluck('total', 'gender');

            $verified = (int) $byGender->sum();
            $male = (int) ($byGender['male'] ?? 0);
            $female = (int) ($byGender['female'] ?? 0);
            $cooperatives = (int) Cooperative::query()->count();

            return [
                self::item($cooperatives, 'Koperasi Berbadan Hukum'),
                self::item($verified, 'Anggota Terverifikasi'),
                self::item($male, 'Anggota Laki-Laki'),
                self::item($female, 'Anggota Perempuan'),
            ];
        });
    }

    /**
     * @return array{value: int, label: string, formatted: string}
     */
    private static function item(int $value, string $label): array
    {
        return [
            'value' => $value,
            'label' => $label,
            'formatted' => number_format($value, 0, ',', '.'),
        ];
    }
}
