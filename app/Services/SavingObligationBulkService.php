<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\SavingObligationBulkGenerateResult;
use App\Data\SavingObligationReleaseResult;
use App\Exceptions\SavingOperationException;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class SavingObligationBulkService
{
    public function generateMonthly(int $cooperativeId, int $periodYear, int $periodMonth): SavingObligationBulkGenerateResult
    {
        $savingTypes = SavingType::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->where('is_auto_generate_monthly', true)
            ->get();

        if ($savingTypes->isEmpty()) {
            throw SavingOperationException::unprocessable(
                'Tidak ada jenis simpanan yang diaktifkan untuk auto-generate bulanan. Silakan aktifkan fitur "Auto Generate Bulanan" di pengaturan jenis simpanan.',
                'saving.no_auto_generate_types',
            );
        }

        $members = Member::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('membership_status', 'active')
            ->get(['id', 'full_name']);

        if ($members->isEmpty()) {
            throw SavingOperationException::unprocessable(
                'Tidak ada anggota aktif untuk generate tagihan.',
                'saving.no_active_members',
            );
        }

        /** @var list<int> $memberIds */
        $memberIds = $members->pluck('id')->map(fn ($id): int => (int) $id)->all();
        /** @var list<int> $savingTypeIds */
        $savingTypeIds = $savingTypes->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $accountKeys = SavingAccount::query()
            ->whereIn('member_id', $memberIds)
            ->whereIn('saving_type_id', $savingTypeIds)
            ->get(['member_id', 'saving_type_id'])
            ->mapWithKeys(fn (SavingAccount $account): array => [
                $this->pairKey((int) $account->member_id, (int) $account->saving_type_id) => true,
            ]);

        $existingKeys = SavingObligation::query()
            ->whereIn('member_id', $memberIds)
            ->whereIn('saving_type_id', $savingTypeIds)
            ->where('period_year', $periodYear)
            ->where('period_month', $periodMonth)
            ->get(['member_id', 'saving_type_id'])
            ->mapWithKeys(fn (SavingObligation $obligation): array => [
                $this->pairKey((int) $obligation->member_id, (int) $obligation->saving_type_id) => true,
            ]);

        /** @var Collection<int, Member> $membersById */
        $membersById = $members->keyBy('id');

        return DB::transaction(function () use (
            $cooperativeId,
            $periodYear,
            $periodMonth,
            $savingTypes,
            $memberIds,
            $accountKeys,
            $existingKeys,
            $membersById,
        ): SavingObligationBulkGenerateResult {
            $created = 0;
            $skipped = 0;
            $failed = 0;
            $errors = [];

            foreach ($savingTypes as $savingType) {
                foreach ($memberIds as $memberId) {
                    $key = $this->pairKey($memberId, (int) $savingType->id);

                    if (! $accountKeys->has($key)) {
                        continue;
                    }

                    if ($existingKeys->has($key)) {
                        $skipped++;

                        continue;
                    }

                    try {
                        SavingObligation::query()->create([
                            'cooperative_id' => $cooperativeId,
                            'member_id' => $memberId,
                            'saving_type_id' => $savingType->id,
                            'period_year' => $periodYear,
                            'period_month' => $periodMonth,
                            'obligated_amount' => $savingType->minimum_amount,
                            'paid_amount' => 0,
                            'remaining_amount' => $savingType->minimum_amount,
                            'status' => 'pending',
                            'is_release' => false,
                        ]);

                        $existingKeys->put($key, true);
                        $created++;
                    } catch (Throwable $e) {
                        $failed++;
                        $memberName = $membersById->get($memberId)?->full_name ?? (string) $memberId;
                        $errors[] = "Error untuk {$memberName} - {$savingType->name}: ".$e->getMessage();
                    }
                }
            }

            return new SavingObligationBulkGenerateResult(
                created: $created,
                skipped: $skipped,
                failed: $failed,
                errors: $errors,
            );
        });
    }

    /**
     * @param  list<int>|null  $savingTypeIds  null berarti semua jenis simpanan
     */
    public function releaseAll(int $cooperativeId, int $periodYear, int $periodMonth, ?array $savingTypeIds = null): SavingObligationReleaseResult
    {
        return DB::transaction(function () use ($cooperativeId, $periodYear, $periodMonth, $savingTypeIds): SavingObligationReleaseResult {
            $obligations = SavingObligation::query()
                ->with(['member', 'savingType'])
                ->where('cooperative_id', $cooperativeId)
                ->where('period_year', $periodYear)
                ->where('period_month', $periodMonth)
                ->where('is_release', false)
                ->when($savingTypeIds !== null, fn ($query) => $query->whereIn('saving_type_id', $savingTypeIds))
                ->lockForUpdate()
                ->get();

            if ($obligations->isEmpty()) {
                throw SavingOperationException::unprocessable(
                    "Tidak ada tagihan yang bisa di-release untuk periode {$periodMonth}/{$periodYear}. Semua tagihan mungkin sudah di-release.",
                    'saving.no_obligations_to_release',
                );
            }

            $released = 0;
            $errors = [];

            foreach ($obligations as $obligation) {
                try {
                    $obligation->update(['is_release' => true]);
                    NotificationService::notifyMemberObligationReleased($obligation->member, $obligation);
                    $released++;
                } catch (Throwable $e) {
                    $memberName = $obligation->member?->full_name ?? (string) $obligation->member_id;
                    $typeName = $obligation->savingType?->name ?? 'jenis simpanan';
                    $errors[] = "Error untuk {$memberName} - {$typeName}: ".$e->getMessage();
                }
            }

            return new SavingObligationReleaseResult(
                released: $released,
                errors: $errors,
                periodYear: $periodYear,
                periodMonth: $periodMonth,
            );
        });
    }

    private function pairKey(int $memberId, int $savingTypeId): string
    {
        return $memberId.':'.$savingTypeId;
    }
}
