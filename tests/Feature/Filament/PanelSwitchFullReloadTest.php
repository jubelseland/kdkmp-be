<?php

use Filament\Facades\Filament;
use Illuminate\Support\Str;

test('links to another panel reload the page while links inside the panel stay spa', function () {
    $panels = Filament::getPanels();

    foreach ($panels as $id => $panel) {
        $exceptions = (new ReflectionProperty($panel, 'spaModeUrlExceptions'))->getValue($panel);
        $exceptions = $exceptions instanceof Closure ? $exceptions() : $exceptions;

        foreach ($panels as $otherId => $other) {
            $url = url($other->getPath());
            $expected = $otherId !== $id;

            expect(Str::is($exceptions, $url))->toBe($expected, "{$id} ke {$otherId}")
                ->and(Str::is($exceptions, "{$url}/halaman"))->toBe($expected, "{$id} ke halaman {$otherId}");
        }
    }
});

test('the cashier page still opens with a full page load', function (string $panelId) {
    $panel = Filament::getPanel($panelId);
    $exceptions = (new ReflectionProperty($panel, 'spaModeUrlExceptions'))->getValue($panel);
    $exceptions = $exceptions instanceof Closure ? $exceptions() : $exceptions;

    expect(Str::is($exceptions, url($panel->getPath().'/contoh/pos')))->toBeTrue();
})->with(['admin', 'koperasi']);
