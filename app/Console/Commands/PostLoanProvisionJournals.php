<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Services\AutoJournalService;
use App\Services\LoanCollectibilityService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PostLoanProvisionJournals extends Command
{
    /**
     * @var string
     */
    protected $signature = 'loan:post-provision-journals {--date= : Tanggal jurnal (Y-m-d), bawaan hari ini}';

    /**
     * @var string
     */
    protected $description = 'Buat jurnal penyesuaian PPAP (draft) agar saldo akun 1110 sesuai kebutuhan penyisihan kolektibilitas';

    public function handle(LoanCollectibilityService $collectibility): int
    {
        $date = $this->option('date') ?: now()->toDateString();
        $created = 0;

        Cooperative::query()
            ->where('status', 'active')
            ->each(function (Cooperative $cooperative) use ($collectibility, $date, &$created): void {
                $required = $collectibility->summary($cooperative->id)['total_provision'];

                $journal = AutoJournalService::createLoanProvisionAdjustment($cooperative->id, $required, $date);

                if ($journal !== null) {
                    $created++;
                    $this->line("{$cooperative->name}: {$journal->journal_number}");
                }
            });

        $this->info("Selesai: {$created} jurnal PPAP dibuat (draft).");

        if ($created > 0) {
            Log::info("PostLoanProvisionJournals: {$created} jurnal PPAP dibuat untuk tanggal {$date}");
        }

        return Command::SUCCESS;
    }
}
