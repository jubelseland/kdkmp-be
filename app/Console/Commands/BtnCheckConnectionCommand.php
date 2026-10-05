<?php

namespace App\Console\Commands;

use App\Services\PaymentGateway\Providers\Btn\BtnVaProvider;
use Illuminate\Console\Command;
use Throwable;

class BtnCheckConnectionCommand extends Command
{
    protected $signature = 'btn:check-connection';

    protected $description = 'Tes koneksi & kredensial BTN SNAP dengan meminta access token B2B baru (tanpa cache)';

    public function handle(BtnVaProvider $provider): int
    {
        $oauthId = (string) config('services.btn.oauth_id');
        $apiKey = (string) config('services.btn.api_key');
        $apiSecret = (string) config('services.btn.api_secret');
        $institutionCode = (string) config('services.btn.institution_code');
        $privateKeyPath = (string) config('services.btn.private_key_path');
        $privateKeyExists = file_exists($privateKeyPath);

        $this->components->info('Konfigurasi BTN');
        $this->components->twoColumnDetail('base_url', (string) config('services.btn.base_url'));
        $this->components->twoColumnDetail('institution_code', "{$institutionCode} (prefix VA: 9{$institutionCode})");
        $this->components->twoColumnDetail('channel_id', (string) config('services.btn.channel_id'));
        $this->components->twoColumnDetail('oauth_id', $this->mask($oauthId));
        $this->components->twoColumnDetail('api_key', $this->mask($apiKey));
        $this->components->twoColumnDetail('api_secret', $apiSecret !== '' ? 'set' : '<fg=red>(empty)</>');
        $this->components->twoColumnDetail('private_key_path', $privateKeyPath);
        $this->components->twoColumnDetail('private_key_exists', $privateKeyExists ? 'yes' : '<fg=red>NO</>');
        $this->newLine();

        if ($oauthId === '' || $apiKey === '' || $apiSecret === '') {
            $this->components->error('BTN_OAUTH_ID / BTN_API_KEY / BTN_API_SECRET belum lengkap di .env');

            return self::FAILURE;
        }

        if (! $privateKeyExists) {
            $this->components->error("Private key tidak ditemukan di {$privateKeyPath}");

            return self::FAILURE;
        }

        $startedAt = microtime(true);

        try {
            $token = $provider->requestFreshAccessToken();
        } catch (Throwable $e) {
            $this->components->error('Error: '.$e->getMessage());

            return self::FAILURE;
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        if (is_string($token) && $token !== '') {
            $this->components->info("Koneksi OK: access token diterima dalam {$durationMs} ms (panjang ".strlen($token).' karakter).');

            return self::SUCCESS;
        }

        $this->components->error("Access token tidak diterima ({$durationMs} ms).");
        $this->components->bulletList([
            'Cek log: grep -E "BTN OAuth (Failed|Error)" storage/logs/laravel-'.now()->format('Y-m-d').'.log',
            'BTN OAuth Failed + status 401 → BTN_OAUTH_ID / private key tidak cocok',
            'BTN OAuth Error (timeout, dll) → jaringan atau whitelist IP server di BTN',
            'Private key BTN tidak valid → isi file .pem bermasalah',
        ]);

        return self::FAILURE;
    }

    private function mask(string $value): string
    {
        return $value === '' ? '<fg=red>(empty)</>' : substr($value, 0, 8).'...';
    }
}
