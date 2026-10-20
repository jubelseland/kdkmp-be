<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\Village;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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

it('mengurutkan koperasi per kecamatan, desa, lalu nama dengan yang belum dipetakan di akhir', function (): void {
    Schema::disableForeignKeyConstraints();
    $suffix = uniqid('', true);

    $districtA = District::create(['code' => 'T'.random_int(1000, 9999).'1', 'name' => 'Kecamatan A', 'regency_id' => 1]);
    $districtB = District::create(['code' => 'T'.random_int(1000, 9999).'2', 'name' => 'Kecamatan B', 'regency_id' => 1]);
    $villageA1 = Village::create(['code' => 'T'.random_int(1000, 9999).'3', 'name' => 'Desa A1', 'district_id' => $districtA->id]);
    $villageB1 = Village::create(['code' => 'T'.random_int(1000, 9999).'4', 'name' => 'Desa B1', 'district_id' => $districtB->id]);

    $make = fn (string $name, ?int $villageId): Cooperative => Cooperative::create([
        'name' => $name,
        'slug' => Str::slug($name).'-'.$suffix,
        'village_id' => $villageId,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $unmapped = $make('AAA Belum Dipetakan', null);
    $b1 = $make('Koperasi B1', $villageB1->id);
    $a1Second = $make('Koperasi A1 Z', $villageA1->id);
    $a1First = $make('Koperasi A1 A', $villageA1->id);

    $ids = Cooperative::query()
        ->whereIn('id', [$unmapped->id, $b1->id, $a1Second->id, $a1First->id])
        ->orderedByRegion()
        ->pluck('id')
        ->all();

    expect($ids)->toBe([$a1First->id, $a1Second->id, $b1->id, $unmapped->id]);

    Schema::enableForeignKeyConstraints();
});
