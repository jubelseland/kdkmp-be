<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('each guest auth page has its own tab title', function (string $url, string $title) {
    $html = $this->withoutVite()->get($url)->assertOk()->getContent();

    expect($html)->toContain('<title>'.$title.' – '.config('app.name').'</title>')
        ->and(substr_count($html, '<title>'))->toBe(1);
})->with([
    'masuk' => ['/login', 'Masuk'],
    'masuk kdkmp' => ['/portal-kdkmp/login', 'Masuk'],
    'daftar' => ['/portal-umum/register', 'Daftar'],
    'lupa kata sandi' => ['/forgot-password', 'Lupa Kata Sandi'],
    'atur ulang' => ['/reset-password/contoh-token', 'Atur Ulang Kata Sandi'],
]);

test('onboarding no longer shows a portal chooser and sends guests to registration', function () {
    $this->get('/onboarding')->assertRedirect('/register');
});

test('confirm password page has its own tab title', function () {
    $this->withoutVite()->actingAs(User::factory()->create())
        ->get(route('password.confirm'))
        ->assertOk()
        ->assertSee('<title>Konfirmasi Kata Sandi – '.config('app.name').'</title>', escape: false);
});

test('verify email page has its own tab title', function () {
    $this->withoutVite()->actingAs(User::factory()->unverified()->create())
        ->get(route('verification.notice'))
        ->assertOk()
        ->assertSee('<title>Verifikasi Email – '.config('app.name').'</title>', escape: false);
});
