<?php

use App\Services\Simkopdes\SimkopdesCrypto;
use Illuminate\Support\Facades\Artisan;

it('prints encrypted nikop and partnership_code', function () {
    config([
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
    ]);

    $crypto = new SimkopdesCrypto(
        (string) config('simkopdes.secret_key'),
        (string) config('simkopdes.secret_key_iv'),
    );

    $nikop = '6300000000220';
    $partnershipCode = 'P7HL2C9AX';

    $exitCode = Artisan::call('simkopdes:encrypt-fields', [
        'nikop' => $nikop,
        'partnership_code' => $partnershipCode,
    ]);

    expect($exitCode)->toBe(0);

    $output = Artisan::output();

    expect($output)->toContain('nikop:');
    expect($output)->toContain($crypto->encryptString($nikop));
    expect($output)->toContain('partnership_code:');
    expect($output)->toContain($crypto->encryptString($partnershipCode));
});

it('fails when simkopdes crypto is not configured', function () {
    config([
        'simkopdes.secret_key' => '',
        'simkopdes.secret_key_iv' => '',
    ]);

    $exitCode = Artisan::call('simkopdes:encrypt-fields', [
        'nikop' => '6300000000220',
        'partnership_code' => 'P7HL2C9AX',
    ]);

    expect($exitCode)->toBe(1);
});
