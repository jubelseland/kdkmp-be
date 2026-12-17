<?php

namespace App\Console\Commands;

use App\Models\SavingType;
use App\Services\NotificationService;
use App\Services\SavingInterestService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendSavingInterestReminders extends Command
{
    protected $signature = 'saving:remind-interest';

    protected $description = 'Ingatkan pengurus bila jasa simpanan bulan lalu belum diproses';

    public function handle(SavingInterestService $interest): int
    {
        $month = CarbonImmutable::now()->startOfMonth()->subMonth();

        $cooperativeIds = SavingType::query()
            ->where('interest_rate', '>', 0)
            ->distinct()
            ->pluck('cooperative_id');

        $reminded = 0;

        foreach ($cooperativeIds as $cooperativeId) {
            if ($interest->runFor($cooperativeId, $month) || $interest->preview($cooperativeId, $month)['rows'] === []) {
                continue;
            }

            NotificationService::notifyInterestPending($cooperativeId, $month);
            $reminded++;
        }

        $this->info("Pengingat dikirim ke {$reminded} koperasi.");

        return self::SUCCESS;
    }
}
