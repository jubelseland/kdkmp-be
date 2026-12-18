<?php

use App\Enums\Education;
use App\Enums\Occupation;

test('occupation and education resolve codes and labels to the stored code', function (string $enum, ?string $input, ?string $expected) {
    expect($enum::fromInput($input)?->value)->toBe($expected);
})->with([
    'code' => [Occupation::class, 'karyawan_swasta', 'karyawan_swasta'],
    'label' => [Occupation::class, 'Karyawan Swasta', 'karyawan_swasta'],
    'loose casing and spacing' => [Occupation::class, '  KARYAWAN  swasta ', 'karyawan_swasta'],
    'label with punctuation' => [Occupation::class, 'Pelajar/Mahasiswa', 'pelajar'],
    'education code in capitals' => [Education::class, 'S1', 's1'],
    'education label' => [Education::class, 'Sarjana (S1/D4)', 's1'],
    'unknown' => [Occupation::class, 'Astronot', null],
    'blank' => [Education::class, '', null],
    'null' => [Education::class, null, null],
]);

test('label falls back to the stored value when it is not recognised', function () {
    expect(Occupation::labelFor('pns'))->toBe('Pegawai Negeri Sipil (PNS)')
        ->and(Occupation::labelFor('Astronot'))->toBe('Astronot')
        ->and(Occupation::labelFor(null))->toBeNull();
});

test('every code and label resolves to its own case', function (string $enum) {
    foreach ($enum::cases() as $case) {
        expect($enum::fromInput($case->value))->toBe($case)
            ->and($enum::fromInput($case->label()))->toBe($case);
    }
})->with([Occupation::class, Education::class]);
