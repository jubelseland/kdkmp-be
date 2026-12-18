<?php

namespace App\Console\Commands;

use App\Models\Loan;
use App\Models\LoanSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class UpdateOverdueLoanSchedules extends Command
{
    /**
     * @var string
     */
    protected $signature = 'loan:update-overdue-schedules {--default-after-days=90 : Hari keterlambatan sebelum pinjaman dinyatakan macet}';

    /**
     * @var string
     */
    protected $description = 'Tandai angsuran pinjaman terlambat, hitung denda, dan nyatakan pinjaman macet';

    public function handle(): int
    {
        $today = now()->startOfDay();
        $defaultAfterDays = max(1, (int) $this->option('default-after-days'));

        $overdueCount = 0;

        LoanSchedule::query()
            ->with('loan.loanType')
            ->whereIn('status', ['pending', 'partial', 'overdue'])
            ->whereDate('due_date', '<', $today)
            ->whereHas('loan', fn ($query) => $query->whereIn('status', ['active', 'defaulted']))
            ->chunkById(200, function ($schedules) use (&$overdueCount): void {
                foreach ($schedules as $schedule) {
                    try {
                        $penalty = $schedule->calculatePenaltyFee();

                        $schedule->update([
                            'status' => 'overdue',
                            'penalty_fee' => $penalty,
                            'penalty_remaining' => max(0, $penalty - (float) $schedule->penalty_paid),
                        ]);

                        $overdueCount++;
                    } catch (\Throwable $e) {
                        Log::error("UpdateOverdueLoanSchedules: gagal memperbarui jadwal #{$schedule->id}: ".$e->getMessage());
                        $this->error("Gagal memperbarui jadwal #{$schedule->id}: {$e->getMessage()}");
                    }
                }
            });

        $defaultedCount = 0;
        $cutoff = $today->copy()->subDays($defaultAfterDays);

        Loan::query()
            ->where('status', 'active')
            ->whereHas('loanSchedules', fn ($query) => $query
                ->where('status', '!=', 'paid')
                ->whereDate('due_date', '<=', $cutoff))
            ->each(function (Loan $loan) use (&$defaultedCount): void {
                try {
                    $loan->update(['status' => 'defaulted']);
                    $defaultedCount++;
                } catch (\Throwable $e) {
                    Log::error("UpdateOverdueLoanSchedules: gagal menandai pinjaman #{$loan->id} macet: ".$e->getMessage());
                    $this->error("Gagal menandai pinjaman #{$loan->id} macet: {$e->getMessage()}");
                }
            });

        $this->info("Selesai: {$overdueCount} angsuran terlambat diperbarui, {$defaultedCount} pinjaman dinyatakan macet.");
        Log::info("UpdateOverdueLoanSchedules: {$overdueCount} angsuran terlambat, {$defaultedCount} pinjaman macet.");

        return Command::SUCCESS;
    }
}
