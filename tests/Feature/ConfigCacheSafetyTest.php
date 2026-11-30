<?php

use App\Models\Product;
use App\Services\FontteWhatsAppService;
use Illuminate\Support\Facades\File;

test('env() is only called from config files', function () {
    $directories = [app_path(), base_path('routes'), resource_path('views'), base_path('bootstrap'), database_path('seeders')];

    $offenders = collect($directories)
        ->flatMap(fn (string $directory): array => File::allFiles($directory))
        ->filter(fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), '.php')
            && ! str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'cache'.DIRECTORY_SEPARATOR))
        ->filter(fn (SplFileInfo $file): bool => (bool) preg_match('/(?<![\w>:$])env\(/', File::get($file->getPathname())))
        ->map(fn (SplFileInfo $file): string => str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname()))
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

test('low stock threshold follows pos config', function () {
    config(['pos.low_stock_threshold' => 10]);

    expect(Product::lowStockThreshold())->toBe(10)
        ->and((new Product)->forceFill(['stock_quantity' => 8])->isLowStock())->toBeTrue()
        ->and((new Product)->forceFill(['stock_quantity' => 11])->isLowStock())->toBeFalse()
        ->and((new Product)->forceFill(['stock_quantity' => 0])->isLowStock())->toBeFalse();
});

test('low stock threshold falls back to the model default', function () {
    config(['pos' => []]);

    expect(Product::lowStockThreshold())->toBe(Product::LOW_STOCK_THRESHOLD);
});

test('fonnte service boots without a configured token', function () {
    config(['services.fonnte.base_url' => null, 'services.fonnte.api_token' => null]);

    $service = new FontteWhatsAppService;

    $read = fn (string $property): string => (fn () => $this->{$property})->call($service);

    expect($read('baseUrl'))->toBe('https://api.fonnte.com')
        ->and($read('apiToken'))->toBe('');
});
