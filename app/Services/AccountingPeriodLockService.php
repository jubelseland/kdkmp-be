<?php

namespace App\Services;

use App\Models\AccountingPeriodLock;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class AccountingPeriodLockService
{
    public function isLocked(int $cooperativeId, CarbonInterface|string $date): bool
    {
        $periodDate = $this->normalizeDate($date);

        return AccountingPeriodLock::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('period_year', $periodDate->year)
            ->where('period_month', $periodDate->month)
            ->exists();
    }

    public function assertUnlocked(int $cooperativeId, CarbonInterface|string $date, string $actionLabel = 'Aksi'): void
    {
        $periodDate = $this->normalizeDate($date);

        if (! $this->isLocked($cooperativeId, $periodDate)) {
            return;
        }

        throw new \RuntimeException(
            "{$actionLabel} tidak dapat dilakukan. Periode {$periodDate->translatedFormat('F Y')} sudah dikunci."
        );
    }

    public function lock(int $cooperativeId, int $year, int $month, ?string $notes = null, ?int $lockedBy = null): AccountingPeriodLock
    {
        $lockedBy ??= Auth::id();

        return AccountingPeriodLock::query()->updateOrCreate(
            [
                'cooperative_id' => $cooperativeId,
                'period_year' => $year,
                'period_month' => $month,
            ],
            [
                'locked_at' => now(),
                'locked_by' => $lockedBy,
                'notes' => $notes,
            ]
        );
    }

    public function unlock(int $cooperativeId, int $year, int $month): bool
    {
        return AccountingPeriodLock::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->delete() > 0;
    }

    /**
     * @return Collection<int, AccountingPeriodLock>
     */
    public function getLockedPeriods(int $cooperativeId, int $limit = 12): Collection
    {
        return AccountingPeriodLock::query()
            ->where('cooperative_id', $cooperativeId)
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->limit($limit)
            ->get();
    }

    private function normalizeDate(CarbonInterface|string $date): CarbonInterface
    {
        if ($date instanceof CarbonInterface) {
            return $date;
        }

        return Carbon::parse($date);
    }
}
