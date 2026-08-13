<?php

use App\Models\ProgramType;
use App\Services\ProgramTypeService;
use Illuminate\Validation\ValidationException;

it('merestore program type soft-deleted dengan code yang sama', function (): void {
    $deleted = ProgramType::create([
        'code' => 'HAJI',
        'name' => 'Haji Lama',
        'is_active' => true,
    ]);
    $deleted->delete();

    $result = app(ProgramTypeService::class)->createOrRestore([
        'code' => 'HAJI',
        'name' => 'Haji Baru',
        'description' => 'Diperbarui',
        'is_active' => true,
    ]);

    expect($result->restored)->toBeTrue()
        ->and($result->programType->id)->toBe($deleted->id)
        ->and($result->programType->deleted_at)->toBeNull()
        ->and($result->programType->name)->toBe('Haji Baru')
        ->and(ProgramType::withTrashed()->where('code', 'HAJI')->count())->toBe(1);
});

it('menolak create program type jika code aktif sudah ada', function (): void {
    ProgramType::create([
        'code' => 'UMRAH',
        'name' => 'Umrah',
        'is_active' => true,
    ]);

    expect(fn () => app(ProgramTypeService::class)->createOrRestore([
        'code' => 'UMRAH',
        'name' => 'Umrah Duplikat',
        'is_active' => true,
    ]))->toThrow(ValidationException::class);
});
