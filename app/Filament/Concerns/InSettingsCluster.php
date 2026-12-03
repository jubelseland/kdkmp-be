<?php

namespace App\Filament\Concerns;

use App\Filament\Clusters\Pengaturan\PengaturanCluster;
use App\Filament\Navigation\CooperativeMenu;
use App\Filament\Navigation\CooperativeSettings;
use BackedEnum;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * Memasukkan resource ke menu Pengaturan. Di panel pengelola koperasi nama, kelompok, dan urutan
 * di menu samping mengikuti {@see CooperativeSettings}; di panel lain tetap bawaan resource.
 */
trait InSettingsCluster
{
    public static function getCluster(): ?string
    {
        return PengaturanCluster::class;
    }

    public static function getNavigationLabel(): string
    {
        return self::cooperativeSetting()['label'] ?? parent::getNavigationLabel();
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return self::cooperativeSetting()['group'] ?? parent::getNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return self::cooperativeSetting()['sort'] ?? parent::getNavigationSort();
    }

    public static function getNavigationIcon(): string|BackedEnum|Htmlable|null
    {
        return self::cooperativeSetting()
            ? CooperativeSettings::icons()[static::class] ?? null
            : parent::getNavigationIcon();
    }

    /**
     * @return array{label: string, group: string, sort: int}|null
     */
    private static function cooperativeSetting(): ?array
    {
        if (! in_array(Filament::getCurrentPanel()?->getId(), CooperativeMenu::PANELS, true)) {
            return null;
        }

        return CooperativeSettings::find(static::class);
    }
}
