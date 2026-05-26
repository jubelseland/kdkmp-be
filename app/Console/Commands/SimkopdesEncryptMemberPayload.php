<?php

namespace App\Console\Commands;

use App\Services\Simkopdes\SimkopdesCrypto;
use Illuminate\Console\Command;
use Throwable;

class SimkopdesEncryptMemberPayload extends Command
{
    /**
     * @var string
     */
    protected $signature = 'simkopdes:encrypt-member-payload
                            {nikop : NIKOP koperasi}
                            {nik : NIK anggota}
                            {nama : Nama lengkap anggota}
                            {--phone= : Nomor telepon}
                            {--email= : Email}
                            {--jenis-kelamin=LAKI-LAKI : LAKI-LAKI atau PEREMPUAN}
                            {--niak= : Nomor anggota / NIAK (opsional)}';

    /**
     * @var string
     */
    protected $description = 'Encrypt PDF §6 member payload for Bruno/Postman (sync-cooperative-member body.data)';

    public function handle(): int
    {
        try {
            $crypto = SimkopdesCrypto::fromConfig();

            $niak = $this->option('niak');
            $payload = [
                'nama' => (string) $this->argument('nama'),
                'jenis_kelamin' => (string) $this->option('jenis-kelamin'),
                'jabatan' => 'ANGGOTA',
                'posisi' => 'ANGGOTA',
                'niak' => $niak !== null && $niak !== '' ? (string) $niak : null,
                'nik' => (string) $this->argument('nik'),
                'phone' => $this->option('phone') !== null && $this->option('phone') !== ''
                    ? (string) $this->option('phone')
                    : null,
                'email' => $this->option('email') !== null && $this->option('email') !== ''
                    ? (string) $this->option('email')
                    : null,
                'nikop' => (string) $this->argument('nikop'),
            ];

            $encrypted = $crypto->encryptJson($payload);

            $this->info('Copy ke Bruno body JSON field "data":');
            $this->newLine();
            $this->line($encrypted);
            $this->newLine();
            $this->comment('Plaintext reference:');
            $this->line(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
