<?php

use App\Enums\CooperativeType;
use App\Exports\CooperativeExport;
use App\Filament\Resources\Cooperatives\Pages\ListCooperatives;
use App\Models\Cooperative;
use App\Models\District;
use App\Models\User;
use App\Models\Village;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Gate::before(fn (): bool => true);
    Schema::disableForeignKeyConstraints();

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs(User::factory()->create(['cooperative_id' => null]));

    $this->districtA = District::create(['code' => 'T'.random_int(1000, 9999).'1', 'name' => 'Kecamatan A', 'regency_id' => 1]);
    $this->districtB = District::create(['code' => 'T'.random_int(1000, 9999).'2', 'name' => 'Kecamatan B', 'regency_id' => 1]);
    $villageA = Village::create(['code' => 'T'.random_int(1000, 9999).'3', 'name' => 'Desa A', 'district_id' => $this->districtA->id]);
    $villageB = Village::create(['code' => 'T'.random_int(1000, 9999).'4', 'name' => 'Desa B', 'district_id' => $this->districtB->id]);

    $make = fn (string $name, int $villageId): Cooperative => Cooperative::create([
        'name' => $name,
        'slug' => Str::slug($name).'-'.uniqid(),
        'village_id' => $villageId,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $this->inB = $make('Koperasi Dalam B', $villageB->id);
    $this->inA = $make('Koperasi Dalam A', $villageA->id);
});

it('export koperasi memakai urutan kecamatan yang sama dengan tabel', function (): void {
    Excel::fake();
    $this->travelTo('2026-10-20 08:00:00');

    Livewire::test(ListCooperatives::class)->callAction('export_excel');

    Excel::assertDownloaded(
        'Data_Koperasi_KDKMP_2026-10-20_080000.xlsx',
        fn (CooperativeExport $export): bool => $export->collection()->pluck('id')->all() === [$this->inA->id, $this->inB->id],
    );
});

it('export koperasi mengikuti filter kecamatan yang aktif di tabel', function (): void {
    Excel::fake();
    $this->travelTo('2026-10-20 08:00:00');

    Livewire::test(ListCooperatives::class)
        ->filterTable('district_id', $this->districtB->id)
        ->callAction('export_excel');

    Excel::assertDownloaded(
        'Data_Koperasi_KDKMP_2026-10-20_080000.xlsx',
        fn (CooperativeExport $export): bool => $export->collection()->pluck('id')->all() === [$this->inB->id],
    );
});
