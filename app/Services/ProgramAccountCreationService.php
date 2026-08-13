<?php

namespace App\Services;

use App\Exceptions\ProgramOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramPackage;
use App\Models\ProgramPackageVariant;
use App\Models\User;
use App\Support\ProgramTenorCalculator;
use Illuminate\Support\Facades\DB;

class ProgramAccountCreationService
{
    /**
     * @param  array{
     *     program_package_id: int,
     *     program_package_variant_id?: int|null,
     *     tenor_months: int,
     *     start_date: string
     * }  $data
     */
    public function create(Member $member, User $user, array $data): ProgramAccount
    {
        $package = ProgramPackage::query()
            ->with('programType')
            ->where('cooperative_id', $user->cooperative_id)
            ->where('is_active', true)
            ->find($data['program_package_id']);

        if (! $package) {
            throw ProgramOperationException::notFound(
                'Paket tabungan tidak ditemukan atau tidak aktif',
                'program.package_not_found',
            );
        }

        if (! $package->programType) {
            throw ProgramOperationException::unprocessable(
                'Paket tabungan tidak memiliki jenis program yang valid',
                'program.invalid_package_type',
            );
        }

        $variant = null;
        if (! empty($data['program_package_variant_id'])) {
            $variant = ProgramPackageVariant::query()
                ->where('program_package_id', $package->id)
                ->find($data['program_package_variant_id']);

            if (! $variant) {
                throw ProgramOperationException::notFound(
                    'Varian paket tidak valid',
                    'program.variant_not_found',
                );
            }
        }

        $targetAmount = $variant ? (float) $variant->price : (float) $package->price;
        $tenorMonths = (int) $data['tenor_months'];
        $preview = ProgramTenorCalculator::preview($targetAmount, $tenorMonths, $data['start_date']);
        $schedule = ProgramTenorCalculator::buildObligationSchedule($targetAmount, $tenorMonths, $data['start_date']);

        return DB::transaction(function () use (
            $user,
            $member,
            $package,
            $variant,
            $preview,
            $schedule,
        ): ProgramAccount {
            $account = ProgramAccount::create([
                'cooperative_id' => $user->cooperative_id,
                'member_id' => $member->id,
                'program_package_id' => $package->id,
                'program_package_variant_id' => $variant?->id,
                'account_number' => NumberGenerator::generateProgramAccountNumber($package->id),
                'target_amount' => $preview['target_amount'],
                'tenor_months' => $preview['tenor_months'],
                'monthly_deposit' => $preview['monthly_deposit'],
                'start_date' => $preview['start_date'],
                'end_date' => $preview['end_date'],
                'status' => 'saving',
                'balance' => 0,
            ]);

            foreach ($schedule as $item) {
                ProgramObligation::create([
                    'cooperative_id' => $account->cooperative_id,
                    'program_account_id' => $account->id,
                    'installment_number' => $item['installment_number'],
                    'period_year' => $item['period_year'],
                    'period_month' => $item['period_month'],
                    'obligated_amount' => $item['obligated_amount'],
                    'paid_amount' => 0,
                    'remaining_amount' => $item['obligated_amount'],
                    'due_date' => $item['due_date'],
                    'status' => 'pending',
                ]);
            }

            return $account;
        });
    }
}
