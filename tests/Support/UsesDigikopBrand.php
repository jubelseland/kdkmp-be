<?php

namespace Tests\Support;

use Illuminate\Foundation\Application;

/**
 * APP_BRAND dibaca saat aplikasi boot (route, view, Volt), jadi harus diisi sebelum aplikasi dibuat.
 */
trait UsesDigikopBrand
{
    public function createApplication(): Application
    {
        $previousBrand = $_ENV['APP_BRAND'] ?? null;
        $this->setBrandEnv('digikop');

        try {
            return parent::createApplication();
        } finally {
            $this->setBrandEnv($previousBrand);
        }
    }

    private function setBrandEnv(?string $brand): void
    {
        if ($brand === null) {
            putenv('APP_BRAND');
            unset($_ENV['APP_BRAND'], $_SERVER['APP_BRAND']);

            return;
        }

        putenv('APP_BRAND='.$brand);
        $_ENV['APP_BRAND'] = $_SERVER['APP_BRAND'] = $brand;
    }
}
