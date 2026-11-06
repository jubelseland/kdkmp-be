<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Services\Simkopdes\SimkopdesPartnershipService;
use Illuminate\Console\Command;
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
    public function handle(SimkopdesPartnershipService $partnershipService): int
    {
        if (! (bool) config('simkopdes.enabled')) {
            $this->warn('SIMKOPDES integration disabled (SIMKOPDES_ENABLED=false).');

            return self::SUCCESS;
        }

        $nikop = trim((string) $this->argument('nikop'));

        $cooperative = Cooperative::query()->where('nik', $nikop)->first();
        if (! $cooperative) {
            $this->error("Koperasi dengan NIKOP {$nikop} tidak ditemukan di KDMP.");

            return self::FAILURE;
        }

        try {
            $result = $partnershipService->submit(
                $cooperative,
                (string) $this->argument('partnership_code'),
                (string) $this->argument('pdf_path'),
            );
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Submit partnership OK.');
        $this->line('HTTP: '.$result['status']);
        $this->line(json_encode($result['json'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
