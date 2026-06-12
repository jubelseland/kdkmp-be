<?php

namespace App\Services;

use App\Data\SavingAccountBackfillResult;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use Illuminate\Support\Facades\Log;

class SavingAccountBackfillService
{
    public function countActiveMembers(int $cooperativeId): int
    {
        return Member::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('membership_status', 'active')
            ->count();
    }

    public function countMembersNeedingAccount(SavingType $savingType): int
    {
        return Member::query()
            ->where('cooperative_id', $savingType->cooperative_id)
            ->where('membership_status', 'active')
            ->whereDoesntHave('savingAccounts', function ($query) use ($savingType): void {
                $query->withTrashed()
                    ->where('saving_type_id', $savingType->id);
            })
            ->count();
    }

    public function backfill(SavingType $savingType): SavingAccountBackfillResult
    {
        if (! $savingType->is_active) {
            throw new \InvalidArgumentException('Jenis simpanan tidak aktif.');
        }

        $created = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];

        Member::query()
            ->where('cooperative_id', $savingType->cooperative_id)
            ->where('membership_status', 'active')
            ->orderBy('id')
            ->chunkById(100, function ($members) use ($savingType, &$created, &$skipped, &$failed, &$errors): void {
                foreach ($members as $member) {
                    if ($this->memberHasSavingAccount($member->id, $savingType->id)) {
                        $skipped++;

                        continue;
                    }

                    try {
                        $member->createSavingAccount($savingType);
                        $created++;
                    } catch (\Throwable $exception) {
                        $failed++;
                        $errors[] = "{$member->full_name}: {$exception->getMessage()}";

                        Log::warning('Backfill rekening simpanan gagal', [
                            'member_id' => $member->id,
                            'saving_type_id' => $savingType->id,
                            'message' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        return new SavingAccountBackfillResult($created, $skipped, $failed, $errors);
    }

    private function memberHasSavingAccount(int $memberId, int $savingTypeId): bool
    {
        return SavingAccount::query()
            ->withTrashed()
            ->where('member_id', $memberId)
            ->where('saving_type_id', $savingTypeId)
            ->exists();
    }
}
