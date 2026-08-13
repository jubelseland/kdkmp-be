<?php

namespace App\Console\Commands;

use App\Contracts\SimkopdesHttpClientInterface;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesHttpExceptionMapper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class SimkopdesSubmitPartnership extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'simkopdes:submit-partnership
                            {nikop : NIKOP koperasi}
                            {partnership_code : Kode partnership dari pihak kementrian}
                            {pdf_path : Path file PDF dokumen_kerjasama (max 25MB)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Submit institution partnership verification (multipart + encrypted fields + PDF)';

    /**
     * Execute the console command.
     */
    public function handle(SimkopdesHttpClientInterface $client, SimkopdesHttpExceptionMapper $exceptionMapper): int
    {
        try {
            if (! (bool) config('simkopdes.enabled')) {
                $this->warn('SIMKOPDES integration disabled (SIMKOPDES_ENABLED=false).');

                return self::SUCCESS;
            }

            $nikop = (string) $this->argument('nikop');
            $partnershipCode = (string) $this->argument('partnership_code');
            $pdfPath = (string) $this->argument('pdf_path');

            if (! File::exists($pdfPath)) {
                $this->error("PDF not found: {$pdfPath}");

                return self::FAILURE;
            }

            $size = File::size($pdfPath);
            if ($size > 25 * 1024 * 1024) {
                $this->error('PDF terlalu besar (maks 25MB).');

                return self::FAILURE;
            }

            $crypto = SimkopdesCrypto::fromConfig();
            $result = $client->submitInstitutionPartnershipVerification(
                $nikop,
                $partnershipCode,
                $pdfPath,
                $crypto,
            );

            $this->info('Submit partnership OK.');
            $this->line('HTTP: '.$result['status']);
            $this->line(json_encode($result['json'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($exceptionMapper->userMessage($e, 'Submit partnership gagal'));

            return self::FAILURE;
        }
    }
}
