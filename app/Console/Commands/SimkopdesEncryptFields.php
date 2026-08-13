<?php

namespace App\Console\Commands;

use App\Services\Simkopdes\SimkopdesCrypto;
use Illuminate\Console\Command;
use Throwable;

class SimkopdesEncryptFields extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'simkopdes:encrypt-fields
                            {nikop : NIKOP koperasi (plaintext)}
                            {partnership_code : Kode partnership (plaintext)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate AES-256-CBC encrypted values for SIMKOPDES multipart fields (Postman/Bruno)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        try {
            $crypto = SimkopdesCrypto::fromConfig();

            $nikop = (string) $this->argument('nikop');
            $partnershipCode = (string) $this->argument('partnership_code');

            $nikopEncrypted = $crypto->encryptString($nikop);
            $partnershipCodeEncrypted = $crypto->encryptString($partnershipCode);

            $this->info('Encrypted values (copy to Postman/Bruno form-data):');
            $this->newLine();
            $this->line('nikop:');
            $this->line($nikopEncrypted);
            $this->newLine();
            $this->line('partnership_code:');
            $this->line($partnershipCodeEncrypted);
            $this->newLine();
            $this->comment('Reminder: send as multipart fields "nikop" and "partnership_code", not plaintext.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
