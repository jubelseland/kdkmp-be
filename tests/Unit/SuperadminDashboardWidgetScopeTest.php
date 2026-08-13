<?php

use App\Enums\CooperativeType;
use App\Filament\Superadmin\Widgets\PlatformStatsOverview as KdkmpPlatformStatsOverview;
use App\Filament\SuperadminUmum\Widgets\PlatformStatsOverview as UmumPlatformStatsOverview;

it('membatasi widget statistik superadmin kdkmp ke tipe kdkmp', function (): void {
    $widget = new KdkmpPlatformStatsOverview;

    $property = new ReflectionProperty(KdkmpPlatformStatsOverview::class, 'cooperativeType');
    $property->setAccessible(true);

    expect($property->getValue($widget))->toBe(CooperativeType::KDKMP);
});

it('membatasi widget statistik superadmin umum ke tipe umum', function (): void {
    $widget = new UmumPlatformStatsOverview;

    $property = new ReflectionProperty(UmumPlatformStatsOverview::class, 'cooperativeType');
    $property->setAccessible(true);

    expect($property->getValue($widget))->toBe(CooperativeType::Umum);
});
