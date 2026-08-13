<?php

namespace App\Console\Commands;

use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesTokenManager;
use Illuminate\Console\Command;
use Throwable;

class SimkopdesTestAuth extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'simkopdes:test-auth';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test authentication + AES config for SIMKOPDES integration';

    /**
     * Execute the console command.
     */
    public function handle(SimkopdesTokenManager $tokenManager): int
    {
        try {
            $token = $tokenManager->getToken();
            $this->info('Auth OK.');
            $this->line('Token length: '.strlen($token));

            $crypto = SimkopdesCrypto::fromConfig();
            $sample = '{"ping":"pong"}';
            $encrypted = $crypto->encryptString($sample);
            $decrypted = $crypto->decryptString($encrypted);

            if ($decrypted !== $sample) {
                $this->error('AES test failed: decrypted payload mismatch.');

                return self::FAILURE;
            }

            $this->info('AES OK.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
