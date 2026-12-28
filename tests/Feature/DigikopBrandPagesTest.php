<?php

use Tests\Support\UsesDigikopBrand;

uses(UsesDigikopBrand::class);

it('serves the DIGIKOP landing and public pages', function (string $path, string $expected) {
    $this->withoutVite()->get($path)->assertOk()->assertSee($expected, false);
})->with([
    ['/', 'KPRI KORPRI Banten'],
    ['/layanan', 'KORPRI'],
    ['/tentang', 'KORPRI'],
    ['/tentang/struktur-organisasi', 'KORPRI'],
    ['/tentang/mars-korpri', 'KORPRI'],
    ['/kontak', 'KORPRI'],
    ['/news', 'KORPRI'],
    ['/privacy-policy', 'KORPRI'],
    ['/terms-of-service', 'KORPRI'],
    ['/sitemap.xml', '<urlset'],
]);

it('uses the DIGIKOP auth pages', function (string $path) {
    $this->withoutVite()->get($path)->assertOk()->assertSee('logo-digikop', false);
})->with(['/login', '/forgot-password', '/reset-password/contoh-token']);

it('registers ASN members through the single registration page', function () {
    $this->withoutVite()->get('/register')->assertOk()->assertSee('NIK / NIP identitas');
    $this->get('/onboarding')->assertRedirect('/register');
});

it('can cache every view on a DIGIKOP server', function () {
    $this->artisan('view:cache')->assertSuccessful();
    $this->artisan('view:clear')->assertSuccessful();
});
