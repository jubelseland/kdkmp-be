<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\Cooperative;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeCooperativeForExportScopeTest(string $slug, CooperativeType $type): Cooperative
{
    return Cooperative::create([
        'name' => 'Koperasi '.$slug,
        'slug' => $slug,
        'village_id' => null,
        'status' => 'active',
        'type' => $type,
    ]);
}

it('membatasi query export superadmin kdkmp ke koperasi kdkmp', function (): void {
    $suffix = uniqid('', true);

    makeCooperativeForExportScopeTest('kdkmp-export-'.$suffix, CooperativeType::KDKMP);
    makeCooperativeForExportScopeTest('umum-export-'.$suffix, CooperativeType::Umum);

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    $types = CooperativeResource::getEloquentQuery()
        ->pluck('type')
        ->unique()
        ->values()
        ->all();

    expect($types)->toBe([CooperativeType::KDKMP])
        ->and(CooperativeResource::getEloquentQuery()->count())->toBe(1);
});

it('membatasi query export superadmin umum ke koperasi umum', function (): void {
    $suffix = uniqid('', true);

    makeCooperativeForExportScopeTest('kdkmp-export-umum-panel-'.$suffix, CooperativeType::KDKMP);
    makeCooperativeForExportScopeTest('umum-export-umum-panel-'.$suffix, CooperativeType::Umum);

    Filament::setCurrentPanel(Filament::getPanel('superadmin-umum'));

    $types = CooperativeResource::getEloquentQuery()
        ->pluck('type')
        ->unique()
        ->values()
        ->all();

    expect($types)->toBe([CooperativeType::Umum])
        ->and(CooperativeResource::getEloquentQuery()->count())->toBe(1);
});
