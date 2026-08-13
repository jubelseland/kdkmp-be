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

    $kdkmp = makeCooperativeForExportScopeTest('kdkmp-export-'.$suffix, CooperativeType::KDKMP);
    $umum = makeCooperativeForExportScopeTest('umum-export-'.$suffix, CooperativeType::Umum);

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    $scoped = CooperativeResource::getEloquentQuery()
        ->whereIn('id', [$kdkmp->id, $umum->id]);

    expect($scoped->pluck('type')->unique()->values()->all())->toBe([CooperativeType::KDKMP])
        ->and($scoped->count())->toBe(1)
        ->and($scoped->value('id'))->toBe($kdkmp->id);
});

it('membatasi query export superadmin umum ke koperasi umum', function (): void {
    $suffix = uniqid('', true);

    $kdkmp = makeCooperativeForExportScopeTest('kdkmp-export-umum-panel-'.$suffix, CooperativeType::KDKMP);
    $umum = makeCooperativeForExportScopeTest('umum-export-umum-panel-'.$suffix, CooperativeType::Umum);

    Filament::setCurrentPanel(Filament::getPanel('superadmin-umum'));

    $scoped = CooperativeResource::getEloquentQuery()
        ->whereIn('id', [$kdkmp->id, $umum->id]);

    expect($scoped->pluck('type')->unique()->values()->all())->toBe([CooperativeType::Umum])
        ->and($scoped->count())->toBe(1)
        ->and($scoped->value('id'))->toBe($umum->id);
});
