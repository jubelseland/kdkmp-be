<?php

use App\Support\BtnExternalId;

it('menghasilkan X-EXTERNAL-ID 16 karakter alfanumerik dengan prefix', function (): void {
    $externalId = BtnExternalId::generate(BtnExternalId::PREFIX_CREATE);

    expect($externalId)->toMatch('/^C[A-Z0-9]{15}$/')
        ->and(BtnExternalId::isValid($externalId))->toBeTrue();
});

it('menghasilkan X-EXTERNAL-ID yang unik per pemanggilan', function (): void {
    $externalIds = collect(range(1, 1000))->map(fn (): string => BtnExternalId::generate(BtnExternalId::PREFIX_INQUIRY));

    expect($externalIds->unique())->toHaveCount(1000);
});

it('menolak prefix yang bukan satu huruf kapital', function (string $prefix): void {
    expect(fn () => BtnExternalId::generate($prefix))->toThrow(InvalidArgumentException::class);
})->with(['', 'c', 'CU', '1']);

it('memvalidasi format X-EXTERNAL-ID sesuai spesifikasi BTN', function (string $externalId, bool $expected): void {
    expect(BtnExternalId::isValid($externalId))->toBe($expected);
})->with([
    'alfanumerik 16' => ['U0123456789ABCDE', true],
    'lebih dari 16' => ['PGU0123456789ABCDEF', false],
    'karakter spesial' => ['U0123-456789ABC', false],
    'kosong' => ['', false],
]);
