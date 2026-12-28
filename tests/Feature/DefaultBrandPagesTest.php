<?php

it('keeps the default landing and auth pages free of DIGIKOP', function (string $path) {
    $this->withoutVite()->get($path)->assertOk()->assertDontSee('digikop', false)->assertDontSee('KORPRI');
})->with(['/', '/login', '/register', '/onboarding', '/forgot-password', '/news', '/privacy-policy']);

it('does not expose DIGIKOP pages', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/layanan', '/tentang', '/kontak', '/tentang/mars-korpri', '/sitemap.xml']);

// view:cache dijalankan saat deploy; view milik brand lain tidak boleh ikut dikompilasi.
it('can cache every view on a default server', function () {
    $this->artisan('view:cache')->assertSuccessful();
    $this->artisan('view:clear')->assertSuccessful();
});
