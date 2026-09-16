<?php

declare(strict_types=1);

namespace App\Support\Pimpinan;

use App\Enums\ConditionClassification;
use App\Enums\SystemUsageLevel;
use App\Filament\Resources\Cooperatives\CooperativeResource;

/**
 * URL daftar KDKMP dengan filter tabel Filament (query string `filters[...]`),
 * dipakai drill-down kartu dashboard pimpinan (Prinsip #6).
 */
final class CooperativeDrilldownUrl
{
    /**
     * @param  array<string, mixed>  $filters  Nilai filter (status, district_id, system_usage, monitoring.*, condition.*)
     */
    public static function make(array $filters = []): string
    {
        $payload = [];

        foreach ($filters as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if (is_array($value)) {
                $nested = array_filter(
                    $value,
                    static fn (mixed $item): bool => $item !== null && $item !== '',
                );

                if ($nested === []) {
                    continue;
                }

                $payload[$name] = $nested;

                continue;
            }

            $payload[$name] = ['value' => $value];
        }

        $base = CooperativeResource::getUrl('index');

        if ($payload === []) {
            return $base;
        }

        return $base.'?'.http_build_query(['filters' => $payload]);
    }

    public static function all(?int $districtId = null): string
    {
        return self::make(array_filter([
            'district_id' => $districtId,
        ]));
    }

    public static function status(string $status, ?int $districtId = null): string
    {
        return self::make(array_filter([
            'status' => $status,
            'district_id' => $districtId,
        ]));
    }

    public static function systemUsage(SystemUsageLevel $level, ?int $districtId = null): string
    {
        return self::make(array_filter([
            'system_usage' => $level->value,
            'district_id' => $districtId,
        ]));
    }

    public static function district(int $districtId): string
    {
        return self::make(['district_id' => $districtId]);
    }

    public static function monitoring(string $status, int $periodId, ?int $districtId = null): string
    {
        return self::make(array_filter([
            'district_id' => $districtId,
            'monitoring' => [
                'reporting_period_id' => $periodId,
                'status' => $status,
            ],
        ]));
    }

    public static function condition(
        ConditionClassification $classification,
        ?int $periodId = null,
        ?int $districtId = null,
    ): string {
        return self::make(array_filter([
            'district_id' => $districtId,
            'condition' => array_filter([
                'level' => $classification->value,
                'reporting_period_id' => $periodId,
            ]),
        ]));
    }
}
