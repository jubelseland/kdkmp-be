<?php

use App\Enums\CooperativeType;
use App\Imports\CooperativeImport;
use App\Models\Cooperative;

it('merestore koperasi soft-deleted saat import ulang dengan nik yang sama', function (): void {
    $nik = '63'.str_pad((string) random_int(10000000000, 99999999999), 11, '0', STR_PAD_LEFT);

    $deleted = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-import-soft-'.uniqid(),
        'nik' => $nik,
        'legal_number' => 'BH-'.uniqid(),
        'name' => 'Koperasi Lama',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'inactive',
        'address' => 'Alamat lama',
    ]);
    $deleted->delete();

    $import = new CooperativeImport(CooperativeType::Umum->value);
    $import->collection(collect([collect([
        'nama_koperasi' => 'Koperasi Dipulihkan',
        'nik' => $nik,
        'nomor_badan_hukum' => 'BH-BARU-'.uniqid(),
        'alamat' => 'Alamat baru',
        'tanggal_berdiri' => '1990-01-01',
    ])]));

    expect($import->getFailureCount())->toBe(0)
        ->and($import->getSuccessCount())->toBe(1);

    $restored = Cooperative::where('nik', $nik)->first();

    expect($restored)->not->toBeNull()
        ->and($restored->id)->toBe($deleted->id)
        ->and($restored->deleted_at)->toBeNull()
        ->and($restored->name)->toBe('Koperasi Dipulihkan')
        ->and($restored->address)->toBe('Alamat baru')
        ->and($restored->type)->toBe(CooperativeType::Umum)
        ->and(Cooperative::withTrashed()->where('nik', $nik)->count())->toBe(1);
});

it('merestore koperasi soft-deleted saat import ulang dengan legal_number yang sama', function (): void {
    $legalNumber = 'BH-LEGAL-'.uniqid();

    $deleted = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-import-legal-'.uniqid(),
        'nik' => null,
        'legal_number' => $legalNumber,
        'name' => 'Koperasi Legal Lama',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'inactive',
    ]);
    $deleted->delete();

    $import = new CooperativeImport;
    $import->collection(collect([collect([
        'nama_koperasi' => 'Koperasi Legal Baru',
        'nomor_badan_hukum' => $legalNumber,
    ])]));

    expect($import->getFailureCount())->toBe(0)
        ->and($import->getSuccessCount())->toBe(1);

    $restored = Cooperative::where('legal_number', $legalNumber)->first();

    expect($restored)->not->toBeNull()
        ->and($restored->id)->toBe($deleted->id)
        ->and($restored->name)->toBe('Koperasi Legal Baru')
        ->and($restored->deleted_at)->toBeNull();
});
