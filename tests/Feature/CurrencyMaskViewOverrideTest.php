<?php

it('memakai override currency mask yang format saat load/edit dan Backspace/Delete', function () {
    $path = str_replace('\\', '/', view()->getFinder()->find('filament-currency::currency-mask'));

    expect($path)
        ->toContain('resources/views/vendor/filament-currency/currency-mask.blade.php')
        ->and(file_get_contents($path))
        ->toContain('formatMoney')
        ->toContain('syncFromInput')
        ->toContain("['Backspace','Delete']");
});

it('memakai override text input column currency mask yang sama', function () {
    $path = str_replace('\\', '/', view()->getFinder()->find('filament-currency::text-input-column'));

    expect($path)
        ->toContain('resources/views/vendor/filament-currency/text-input-column.blade.php')
        ->and(file_get_contents($path))
        ->toContain("['Backspace','Delete']");
});
