<?php

use App\Enums\CooperativeType;
use App\Imports\CooperativeImport;
use App\Models\Cooperative;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('menyimpan jenis koperasi sesuai argumen importer', function (): void {
    $suffix = uniqid('', true);
    $name = 'Koprasi Import '.$suffix;

    $import = new CooperativeImport(CooperativeType::Umum->value);
    $import->collection(collect([collect([
        'nama_koperasi' => $name,
        'tanggal_berdiri' => '1988-01-01',
    ])]));

    $record = Cooperative::where('name', $name)->first();

    expect($record)->not->toBeNull()
        ->and($record->type)->toBe(CooperativeType::Umum);
});

it('defaults importer ke kdkmp', function (): void {
    $suffix = uniqid('', true);
    $name = 'Koprasi Import KDKMP '.$suffix;

    $import = new CooperativeImport;
    $import->collection(collect([collect([
        'nama_koperasi' => $name,
    ])]));

    expect(Cooperative::where('name', $name)->first()?->type)->toBe(CooperativeType::KDKMP);
});
