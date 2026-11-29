<?php

declare(strict_types=1);

beforeEach(function () {
    config([
        'api-docs.enabled' => null,
        'api-docs.username' => null,
        'api-docs.password' => null,
    ]);
});

it('menutup dokumentasi di luar local bila tidak diaktifkan', function (string $path) {
    config(['api-docs.username' => 'docs', 'api-docs.password' => 'rahasia-uji']);

    $this->withBasicAuth('docs', 'rahasia-uji')->get($path)->assertNotFound();
})->with(['/docs/api', '/docs/api.json']);

it('tetap menutup dokumentasi yang aktif tanpa kredensial terkonfigurasi', function (string $path) {
    config(['api-docs.enabled' => true]);

    $this->get($path)->assertNotFound();
})->with(['/docs/api', '/docs/api.json']);

it('meminta Basic Auth yang benar', function (string $path) {
    config(['api-docs.enabled' => true, 'api-docs.username' => 'docs', 'api-docs.password' => 'rahasia-uji']);

    $this->get($path)->assertUnauthorized()->assertHeader('WWW-Authenticate');
    $this->withBasicAuth('docs', 'salah')->get($path)->assertUnauthorized();
})->with(['/docs/api', '/docs/api.json']);

it('menampilkan halaman dokumentasi dengan aset yang diizinkan CSP', function () {
    config(['api-docs.enabled' => true, 'api-docs.username' => 'docs', 'api-docs.password' => 'rahasia-uji']);

    $this->withBasicAuth('docs', 'rahasia-uji')
        ->get('/docs/api')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('https://cdn.jsdelivr.net/npm/@stoplight/elements@8.4.2/styles.min.css', false)
        ->assertDontSee('unpkg.com', false);
});

it('menyajikan spec JSON kepada pengguna berkredensial', function () {
    config(['api-docs.enabled' => true, 'api-docs.username' => 'docs', 'api-docs.password' => 'rahasia-uji']);

    $this->withBasicAuth('docs', 'rahasia-uji')
        ->get('/docs/api.json')
        ->assertOk()
        ->assertJsonStructure(['openapi', 'info', 'servers', 'paths', 'components']);
});

it('terbuka tanpa kredensial di local', function () {
    app()->detectEnvironment(fn (): string => 'local');

    $this->get('/docs/api')->assertOk();
});

it('dapat dimatikan di local', function () {
    app()->detectEnvironment(fn (): string => 'local');
    config(['api-docs.enabled' => false]);

    $this->get('/docs/api')->assertNotFound();
});
