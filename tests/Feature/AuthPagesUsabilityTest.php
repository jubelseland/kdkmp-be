<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('auth pages stay in light mode regardless of the device theme', function (string $route) {
    $html = $this->withoutVite()->get(route($route))->assertOk()->getContent();

    expect($html)
        ->toContain("classList.remove('dark')")
        ->not->toContain('prefers-color-scheme');
})->with([
    'login',
    'portal.kdkmp.login',
    'portal.general.register',
    'password.request',
]);

test('forgot password page is in Indonesian', function () {
    $this->withoutVite()->get(route('password.request'))
        ->assertOk()
        ->assertSee('Lupa kata sandi')
        ->assertSee('Kirim link reset kata sandi')
        ->assertDontSee('Forgot password')
        ->assertDontSee('Email password reset link');
});

test('reset password page is in Indonesian', function () {
    $this->withoutVite()->get(route('password.reset', ['token' => 'contoh-token']))
        ->assertOk()
        ->assertSee('Atur ulang kata sandi')
        ->assertDontSee('Please enter your new password below');
});

test('confirm password page is in Indonesian', function () {
    $this->withoutVite()->actingAs(User::factory()->create())
        ->get(route('password.confirm'))
        ->assertOk()
        ->assertSee('Konfirmasi Kata Sandi')
        ->assertDontSee('This is a secure area');
});

test('onboarding can grow taller than the screen so buttons stay reachable', function () {
    $html = $this->withoutVite()->get(route('onboarding'))->assertOk()->getContent();

    expect($html)
        ->toContain('min-h-dvh')
        ->not->toContain('height:100dvh')
        ->not->toContain('absolute inset-x-0 bottom-4');
});
