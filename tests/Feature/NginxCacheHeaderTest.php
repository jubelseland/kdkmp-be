<?php

use Illuminate\Support\Facades\File;

/**
 * Pola URI yang oleh docker/nginx.conf dibebaskan dari header no-store.
 */
function nginxCacheableAssetPattern(): string
{
    preg_match('/map \$request_uri \$php_cache_control\s*\{.*?"~(.+?)"\s+"";/s', File::get(base_path('docker/nginx.conf')), $matches);

    expect($matches)->toHaveKey(1);

    return '#'.$matches[1].'#';
}

test('livewire and flux assets keep the cache headers sent by the application', function (string $uri) {
    expect(preg_match(nginxCacheableAssetPattern(), $uri))->toBe(1);
})->with([
    '/livewire-593230d2/livewire.min.js?id=a964a3c8',
    '/livewire-593230d2/livewire.js',
    '/livewire-593230d2/livewire.csp.min.js.map',
    '/flux/flux.min.js?id=cf296189',
    '/flux/editor.css',
    '/flux/phone-utils.js',
]);

test('pages and dynamic endpoints are never cached by the browser', function (string $uri) {
    expect(preg_match(nginxCacheableAssetPattern(), $uri))->toBe(0);
})->with([
    '/',
    '/login',
    '/admin?file=/flux/flux.min.js',
    '/livewire-593230d2/update',
    '/livewire-593230d2/upload-file',
    '/livewire-593230d2/preview-file/foto.js',
    '/flux/flags/id',
    '/api/v1/products',
]);

test('the php location uses the mapped cache header', function () {
    expect(File::get(base_path('docker/nginx.conf')))
        ->toContain('add_header Cache-Control $php_cache_control;');
});
