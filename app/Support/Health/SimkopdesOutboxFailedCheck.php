<?php

namespace App\Support\Health;

use App\Models\SimkopdesOutbox;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/**
 * Memantau item outbox SIMKOPDES yang gagal permanen (melewati batas percobaan)
 * dan menunggu retry manual dari superadmin.
 */
class SimkopdesOutboxFailedCheck extends Check
{
    protected int $warnWhenFailedMoreThan = 0;

    protected int $failWhenFailedMoreThan = 50;

    public function warnWhenFailedMoreThan(int $count): static
    {
        $this->warnWhenFailedMoreThan = $count;

        return $this;
    }

    public function failWhenFailedMoreThan(int $count): static
    {
        $this->failWhenFailedMoreThan = $count;

        return $this;
    }

    public function run(): Result
    {
        $failedCount = SimkopdesOutbox::query()->where('status', 'failed')->count();

        $result = Result::make()
            ->meta(['failed' => $failedCount])
            ->shortSummary("{$failedCount} item gagal");

        $message = "{$failedCount} item outbox SIMKOPDES berstatus gagal dan perlu ditinjau/retry manual.";

        if ($failedCount > $this->failWhenFailedMoreThan) {
            return $result->failed($message);
        }

        if ($failedCount > $this->warnWhenFailedMoreThan) {
            return $result->warning($message);
        }

        return $result->ok();
    }
}
