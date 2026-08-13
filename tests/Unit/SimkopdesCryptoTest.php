<?php

use App\Services\Simkopdes\SimkopdesCrypto;
use Tests\TestCase;

uses(TestCase::class);

it('encrypts and decrypts using AES-256-CBC roundtrip', function () {
    $crypto = new SimkopdesCrypto(
        '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p', // 32 chars example from PDF
        '1234567890abcdef', // 16 bytes IV
    );

    $plain = '{"koperasi":{"nik":123}}';
    $cipher = $crypto->encryptString($plain);

    expect($cipher)->not->toBe($plain);
    expect($crypto->decryptString($cipher))->toBe($plain);
});
