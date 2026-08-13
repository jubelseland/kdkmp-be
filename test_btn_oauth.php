<?php

use App\Services\PaymentGateway\Providers\Btn\BtnVaProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

echo "Testing BTN OAuth (VA KMP)...\n\n";

$baseUrl = (string) config('services.btn.base_url');
$oauthId = (string) config('services.btn.oauth_id');
$apiKey = (string) config('services.btn.api_key');
$institutionCode = (string) config('services.btn.institution_code');
$privateKeyPath = (string) config('services.btn.private_key_path');
$isProduction = (bool) config('services.btn.is_production');

echo "Config:\n";
echo '  base_url         : '.$baseUrl."\n";
echo '  is_production    : '.($isProduction ? 'true' : 'false')."\n";
echo '  institution_code : '.$institutionCode."\n";
echo '  oauth_id         : '.(strlen($oauthId) > 8 ? substr($oauthId, 0, 8).'...' : ($oauthId !== '' ? $oauthId : '(empty)'))."\n";
echo '  api_key          : '.(strlen($apiKey) > 8 ? substr($apiKey, 0, 8).'...' : ($apiKey !== '' ? $apiKey : '(empty)'))."\n";
echo '  private_key_path : '.$privateKeyPath."\n";
echo '  private_key_exists: '.(file_exists($privateKeyPath) ? 'yes' : 'NO')."\n\n";

if ($oauthId === '' || $apiKey === '' || (string) config('services.btn.api_secret') === '') {
    echo "FAILED: BTN_OAUTH_ID / BTN_API_KEY / BTN_API_SECRET belum lengkap di .env\n";
    exit(1);
}

if (! file_exists($privateKeyPath)) {
    echo "FAILED: Private key tidak ditemukan di {$privateKeyPath}\n";
    exit(1);
}

try {
    // Pastikan request benar-benar hit BTN, bukan ambil dari cache lama
    Cache::forget('btn_access_token');

    $provider = app(BtnVaProvider::class);

    $reflection = new ReflectionClass($provider);
    $method = $reflection->getMethod('getAccessToken');
    $method->setAccessible(true);

    echo "Requesting access token...\n";
    $token = $method->invoke($provider);

    if (is_string($token) && $token !== '') {
        echo "SUCCESS!\n";
        echo 'Access Token (prefix): '.substr($token, 0, 40)."...\n";
        echo 'Token Length         : '.strlen($token)." characters\n";
        exit(0);
    }

    echo "FAILED!\n";
    echo "No token received. Check storage/logs/laravel.log for details.\n";
    exit(1);
} catch (Throwable $e) {
    echo "ERROR!\n";
    echo 'Message: '.$e->getMessage()."\n";
    echo 'File   : '.$e->getFile().':'.$e->getLine()."\n";
    echo "\nStack trace:\n";
    echo $e->getTraceAsString()."\n";
    exit(1);
}
