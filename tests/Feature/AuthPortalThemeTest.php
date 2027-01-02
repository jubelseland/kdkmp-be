<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('forgot password uses the general theme without a portal', function (string $url) {
    $this->withoutVite()->get($url)
        ->assertOk()
        ->assertSee('!bg-brand', escape: false)
        ->assertSee('logo-auth-eksisting.webp')
        ->assertSee('href="'.route('login').'"', escape: false)
        ->assertDontSee('bg-red-600');
})->with([
    '/forgot-password',
    '/forgot-password?portal=tidak-dikenal',
    '/forgot-password?portal[]=kdkmp',
]);

test('forgot password keeps the kdkmp theme and returns to the kdkmp login', function () {
    $this->withoutVite()->get(route('password.request', ['portal' => 'kdkmp']))
        ->assertOk()
        ->assertSee('!bg-red-600', escape: false)
        ->assertSee('from-red-600')
        ->assertSee('logo-auth-kdkmp.webp')
        ->assertSee('href="'.route('portal.kdkmp.login').'"', escape: false)
        ->assertDontSee('!bg-brand', escape: false);
});

test('forgot password returns to the general portal login', function () {
    $this->withoutVite()->get(route('password.request', ['portal' => 'general']))
        ->assertOk()
        ->assertSee('href="'.route('portal.general.login').'"', escape: false);
});

test('portal theme survives a livewire update', function () {
    Livewire::withQueryParams(['portal' => 'kdkmp'])
        ->test('auth.forgot-password')
        ->set('email', 'tidak-ada@example.com')
        ->call('sendPasswordResetLink')
        ->assertSet('authPortal', 'kdkmp')
        ->assertSeeHtml('!bg-red-600')
        ->assertSeeHtml('logo-auth-kdkmp.webp');
});

test('login pages pass their portal to forgot password', function (string $route, array $query) {
    $this->withoutVite()->get(route($route))
        ->assertOk()
        ->assertSee('href="'.route('password.request', $query).'"', escape: false);
})->with([
    'kdkmp' => ['portal.kdkmp.login', ['portal' => 'kdkmp']],
    'general' => ['portal.general.login', ['portal' => 'general']],
    'tanpa portal' => ['login', []],
]);

test('reset password button uses the default accent', function () {
    $this->withoutVite()->get(route('password.reset', ['token' => 'contoh-token']))
        ->assertOk()
        ->assertSee('!bg-brand', escape: false)
        ->assertDontSee('bg-red-600');
});

test('shared pages keep the default mascot', function (string $path, int $status) {
    $this->withoutVite()->get($path)
        ->assertStatus($status)
        ->assertSee('logo-maskot.webp', false)
        ->assertDontSee('logo-digikop', false);
})->with([
    ['/login', 200],
    ['/portal-umum/register', 200],
    ['/onboarding', 200],
    ['/halaman-tidak-ada', 404],
]);

test('login keeps the default text and registration link', function () {
    $this->withoutVite()->get(route('login'))
        ->assertOk()
        ->assertSee('untuk melanjutkan ke dashboard.')
        ->assertSee('href="'.route('onboarding').'"', escape: false);
});

test('every brand defines the same shared colour tokens', function () {
    $tokens = function (string $file): array {
        preg_match('/@theme inline \{(.*?)\n\}/s', file_get_contents(resource_path($file)), $block);
        preg_match_all('/(--color-[\w-]+):/', $block[1] ?? '', $names);

        return $names[1];
    };

    expect($tokens('css/brands/digikop/app.css'))
        ->not->toBeEmpty()
        ->toBe($tokens('css/app.css'));
});
