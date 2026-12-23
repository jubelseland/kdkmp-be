<?php

namespace App\Console\Commands;

use App\Services\JournalFailureService;
use Illuminate\Console\Command;

class RetryFailedJournals extends Command
{
    protected $signature = 'journal:retry-failed';

    protected $description = 'Coba ulang jurnal otomatis yang gagal dibuat dan temukan transaksi yang jurnalnya belum ada';

    public function handle(JournalFailureService $service): int
    {
        $result = $service->sweep();

        $this->info("Ditemukan baru: {$result['found']}, dicoba ulang: {$result['retried']}, berhasil: {$result['resolved']}.");

        return self::SUCCESS;
    }
}
