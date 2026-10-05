<?php

use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();

    if (! is_dir(storage_path('keys'))) {
        mkdir(storage_path('keys'), 0777, true);
    }

    if (! file_exists(storage_path('keys/btn_private_key.pem'))) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        file_put_contents(storage_path('keys/btn_private_key.pem'), $privateKey);
    }

    config([
        'services.btn.base_url' => 'https://devapi.btn.co.id/snap/v1',
        'services.btn.oauth_id' => 'test-oauth-id',
        'services.btn.api_key' => 'test-api-key',
        'services.btn.api_secret' => 'test-api-secret',
        'services.btn.private_key_path' => storage_path('keys/btn_private_key.pem'),
        'services.btn.retry_delays_ms' => [0],
    ]);
});

it('berhasil saat BTN mengembalikan access token baru', function (): void {
    Http::fake(['*/access-token/b2b' => Http::response(['accessToken' => 'fresh-token', 'expiresIn' => 900])]);

    $this->artisan('btn:check-connection')
        ->expectsOutputToContain('Koneksi OK')
        ->assertSuccessful();

    Http::assertSentCount(1);
});

it('gagal saat BTN menolak kredensial', function (): void {
    Http::fake(['*/access-token/b2b' => Http::response(['responseCode' => '4017300'], 401)]);

    $this->artisan('btn:check-connection')
        ->expectsOutputToContain('Access token tidak diterima')
        ->assertFailed();
});

it('gagal tanpa menghubungi BTN saat kredensial belum lengkap', function (): void {
    config(['services.btn.api_secret' => '']);

    $this->artisan('btn:check-connection')
        ->expectsOutputToContain('belum lengkap')
        ->assertFailed();

    Http::assertNothingSent();
});

it('gagal tanpa menghubungi BTN saat private key tidak ada', function (): void {
    config(['services.btn.private_key_path' => storage_path('keys/tidak-ada.pem')]);

    $this->artisan('btn:check-connection')
        ->expectsOutputToContain('Private key tidak ditemukan')
        ->assertFailed();

    Http::assertNothingSent();
});
