<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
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

it('keeps web registration closed', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with(['/register', '/portal-umum/register', '/portal-kdkmp/register', '/onboarding']);

it('does not list registration in the sitemap', function () {
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('/register');
});

it('keeps mobile registration open', function () {
    expect(Route::getRoutes()->match(Request::create('/api/v1/auth/register', 'POST'))->getActionMethod())
        ->toBe('register');
});

it('can cache every view on a DIGIKOP server', function () {
    $this->artisan('view:cache')->assertSuccessful();
    $this->artisan('view:clear')->assertSuccessful();
});

it('shows the DIGIKOP logo and no default mascot on shared pages', function (string $path, int $status) {
    $this->withoutVite()->get($path)
        ->assertStatus($status)
        ->assertSee('logo-digikop-mark', false)
        ->assertDontSee('logo-maskot.webp', false);
})->with([
    ['/login', 200],
    ['/portal-umum/login', 200],
    ['/forgot-password?portal=general', 200],
    ['/halaman-tidak-ada', 404],
]);

it('keeps the DIGIKOP login text and hides the registration link', function () {
    $this->withoutVite()->get('/login')
        ->assertOk()
        ->assertSee('Masukkan email dan kata sandi untuk melanjutkan.')
        ->assertDontSee('Belum punya akun?');
});
