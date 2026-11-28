<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

function createCooperativeOfType(string $name, CooperativeType $type): Cooperative
{
    return Cooperative::query()->create([
        'village_id' => null,
        'name' => $name,
        'type' => $type,
        'status' => 'active',
    ]);
}

test('ops tenant list only loads the columns the tenant menu needs, once per request', function () {
    $kdkmpA = createCooperativeOfType('Koperasi Desa A', CooperativeType::KDKMP);
    $kdkmpB = createCooperativeOfType('Koperasi Desa B', CooperativeType::KDKMP);
    createCooperativeOfType('Koperasi Umum C', CooperativeType::Umum);

    $ops = User::factory()->ops()->create();
    $panel = Filament::getPanel('admin');

    DB::enableQueryLog();

    $tenants = $ops->getTenants($panel);
    $ops->getTenants($panel);

    $tenantQueries = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => str_contains($query['query'], 'cooperatives'));

    expect($tenants->pluck('id')->all())->toBe([$kdkmpA->id, $kdkmpB->id])
        ->and(array_keys($tenants->first()->getAttributes()))->toEqualCanonicalizing(['id', 'slug', 'name', 'type', 'logo'])
        ->and($tenantQueries)->toHaveCount(1)
        ->and($tenants->first()->getFilamentAvatarUrl())->toEndWith('assets/logos/avatar-kdmp.png');
});

test('ops tenant list is filtered per panel type', function () {
    createCooperativeOfType('Koperasi Desa A', CooperativeType::KDKMP);
    $umum = createCooperativeOfType('Koperasi Umum C', CooperativeType::Umum);

    $ops = User::factory()->ops()->create();

    expect($ops->getTenants(Filament::getPanel('koperasi'))->pluck('id')->all())->toBe([$umum->id]);
});

test('cooperative avatars used in lists are small files', function (string $path) {
    expect(File::size(public_path($path)))->toBeLessThan(32 * 1024);
})->with([
    'assets/logos/avatar-kdmp.png',
    'assets/logos/avatar-kdkmp.png',
    'assets/logos/avatar-koperasi.png',
]);

test('filament dropdowns do not hydrate whole tables with ::all()', function () {
    $offenders = collect(File::allFiles(app_path('Filament')))
        ->filter(fn (SplFileInfo $file): bool => (bool) preg_match('/::all\(\)->pluck\(/', File::get($file->getPathname())))
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

test('hot paths no longer wrap date columns in SQL functions', function () {
    $offenders = collect(File::allFiles(app_path()))
        ->reject(fn (SplFileInfo $file): bool => str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'Console'.DIRECTORY_SEPARATOR)
            || str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'Exports'.DIRECTORY_SEPARATOR)
            || $file->getFilename() === 'DateRangeQueryMacros.php')
        ->filter(fn (SplFileInfo $file): bool => (bool) preg_match(
            '/(->|::)where(Date|Month|Year|Day)\(/',
            preg_replace('#^\s*//.*$#m', '', File::get($file->getPathname())),
        ))
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});
