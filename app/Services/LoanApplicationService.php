<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\LoanOperationException;
use App\Helpers\NumberGenerator;
use App\Models\Loan;
use App\Models\LoanSchedule;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\SavingAccount;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Support\LoanScheduleCalculator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LoanApplicationService
{
    public function __construct(
        private readonly LoanRepositoryInterface $loanRepository,
    ) {}

    /**
     * @param  array{
     *     loan_type_id: int,
     *     amount: float|int|string,
     *     term_months: int,
     *     purpose: string,
     *     member_bank_account_id: int,
     *     collateral_file?: UploadedFile|null
     * }  $data
     */
    public function store(Member $member, array $data): Loan
    {
        $loanType = $this->resolveActiveLoanType((int) $member->cooperative_id, (int) $data['loan_type_id']);
        $this->assertAmountWithinRange((float) $data['amount'], $loanType);
        $this->assertTermWithinRange((int) $data['term_months'], $loanType);
        $this->assertWithinSavingsLimit($member, (float) $data['amount'], $loanType);
        $this->resolveActiveBankAccount((int) $member->id, (int) $data['member_bank_account_id']);

        if ($this->loanRepository->hasInFlightApplication((int) $member->id)) {
            throw LoanOperationException::badRequest(
                'Anda masih memiliki pengajuan pinjaman yang sedang diproses',
                'loan.pending_exists',
            );
        }

        return DB::transaction(function () use ($member, $data, $loanType) {
            $loanNumber = NumberGenerator::generateLoanNumber((int) $member->cooperative_id);
            $amount = (float) $data['amount'];
            $termMonths = (int) $data['term_months'];
            $totals = LoanScheduleCalculator::totals($amount, $termMonths, (float) $loanType->interest_rate);

            $collateralFile = null;
            if (($data['collateral_file'] ?? null) instanceof UploadedFile) {
                $file = $data['collateral_file'];
                $fileName = 'collateral_'.$loanNumber.'_'.time().'.'.$file->getClientOriginalExtension();
                $collateralFile = $file->storeAs('loan_collaterals', $fileName, 's3');
            }

            $provisionFee = LoanScheduleCalculator::feeAmount(
                $amount,
                (float) ($loanType->provision_fee_value ?? 0),
                (string) ($loanType->provision_fee_type ?? 'nominal'),
            );
            $otherFee = LoanScheduleCalculator::feeAmount(
                $amount,
                (float) ($loanType->other_fee_value ?? 0),
                (string) ($loanType->other_fee_type ?? 'nominal'),
            );

            $loan = $this->loanRepository->create([
                'cooperative_id' => $member->cooperative_id,
                'member_id' => $member->id,
                'loan_type_id' => $data['loan_type_id'],
                'member_bank_account_id' => $data['member_bank_account_id'],
                'loan_number' => $loanNumber,
                'amount' => $amount,
                'requested_amount' => $amount,
                'term_months' => $termMonths,
                'interest_rate' => $loanType->interest_rate,
                'admin_fee' => $loanType->adminFeeFor($amount),
                'provision_fee' => $provisionFee,
                'other_fee' => $otherFee,
                'total_loan_amount' => $totals['total_payment'],
                'application_date' => now()->toDateString(),
                'purpose' => $data['purpose'],
                'collateral_file' => $collateralFile ? [$collateralFile] : null,
                'status' => 'pending',
            ]);

            return $loan->load(['loanType', 'memberBankAccount', 'member']);
        });
    }

    /**
     * @param  array{
     *     amount?: float|int|string,
     *     term_months?: int,
     *     purpose?: string,
     *     member_bank_account_id?: int,
     *     collateral_file?: UploadedFile|null
     * }  $data
     * @return array{id: int, loan_number: string, amount: float, term_months: int, total_loan_amount: float, status: string, updated_at: string|null}
     */
    public function update(Member $member, int $loanId, array $data): array
    {
        $loan = $this->loanRepository->findPendingByMember($loanId, (int) $member->id);

        if (! $loan) {
            throw LoanOperationException::notFound(
                'Pengajuan pinjaman tidak ditemukan atau tidak dapat diubah',
                'loan.not_found',
            );
        }

        return DB::transaction(function () use ($member, $loan, $data) {
            if (array_key_exists('amount', $data) || array_key_exists('term_months', $data)) {
                $amount = (float) ($data['amount'] ?? $loan->amount);
                $termMonths = (int) ($data['term_months'] ?? $loan->term_months);
                $loanType = $loan->loanType;

                $this->assertAmountWithinRange($amount, $loanType);
                $this->assertTermWithinRange($termMonths, $loanType);
                $this->assertWithinSavingsLimit($member, $amount, $loanType);

                $totals = LoanScheduleCalculator::totals($amount, $termMonths, (float) $loan->interest_rate);
                $provisionFee = LoanScheduleCalculator::feeAmount(
                    $amount,
                    (float) ($loanType->provision_fee_value ?? 0),
                    (string) ($loanType->provision_fee_type ?? 'nominal'),
                );
                $otherFee = LoanScheduleCalculator::feeAmount(
                    $amount,
                    (float) ($loanType->other_fee_value ?? 0),
                    (string) ($loanType->other_fee_type ?? 'nominal'),
                );

                $this->loanRepository->update($loan, [
                    'amount' => $amount,
                    'requested_amount' => $amount,
                    'term_months' => $termMonths,
                    'total_loan_amount' => $totals['total_payment'],
                    'admin_fee' => $loanType->admin_fee_type === 'percentage' ? $loanType->adminFeeFor($amount) : $loan->admin_fee,
                    'provision_fee' => $provisionFee,
                    'other_fee' => $otherFee,
                ]);
            }

            $updateData = [];

            if (array_key_exists('purpose', $data)) {
                $updateData['purpose'] = $data['purpose'];
            }

            if (array_key_exists('member_bank_account_id', $data)) {
                $this->resolveActiveBankAccount((int) $member->id, (int) $data['member_bank_account_id']);
                $updateData['member_bank_account_id'] = $data['member_bank_account_id'];
            }

            if (($data['collateral_file'] ?? null) instanceof UploadedFile) {
                if ($loan->collateral_file) {
                    foreach ((array) $loan->collateral_file as $file) {
                        Storage::disk('s3')->delete($file);
                    }
                }

                $file = $data['collateral_file'];
                $fileName = 'collateral_'.$loan->loan_number.'_'.time().'.'.$file->getClientOriginalExtension();
                $collateralFile = $file->storeAs('loan_collaterals', $fileName, 's3');
                $updateData['collateral_file'] = [$collateralFile];
            }

            if ($updateData !== []) {
                $this->loanRepository->update($loan, $updateData);
            }

            $loan->refresh();

            return [
                'id' => $loan->id,
                'loan_number' => $loan->loan_number,
                'amount' => (float) $loan->amount,
                'term_months' => $loan->term_months,
                'total_loan_amount' => (float) $loan->total_loan_amount,
                'status' => $loan->status,
                'updated_at' => $loan->updated_at?->toISOString(),
            ];
        });
    }

    /**
     * @return array{id: int, loan_number: string, status: string, cancelled_at: string}
     */
    public function cancel(Member $member, int $loanId): array
    {
        $loan = $this->loanRepository->findPendingByMember($loanId, (int) $member->id);

        if (! $loan) {
            throw LoanOperationException::notFound(
                'Pengajuan pinjaman tidak ditemukan atau tidak dapat dibatalkan',
                'loan.not_found',
            );
        }

        $this->loanRepository->cancel($loan);

        return [
            'id' => $loan->id,
            'loan_number' => $loan->loan_number,
            'status' => 'cancelled',
            'cancelled_at' => now()->toISOString(),
        ];
    }

    /**
     * @param  array{loan_type_id: int, amount: float|int|string, term_months: int}  $data
     * @return array<string, mixed>
     */
    public function estimate(Member $member, array $data): array
    {
        $loanType = $this->resolveActiveLoanType((int) $member->cooperative_id, (int) $data['loan_type_id']);
        $amount = (float) $data['amount'];
        $termMonths = (int) $data['term_months'];

        $this->assertAmountWithinRange($amount, $loanType);
        $this->assertTermWithinRange($termMonths, $loanType);
        $this->assertWithinSavingsLimit($member, $amount, $loanType);

        $interestRate = (float) $loanType->interest_rate;
        $adminFee = $loanType->adminFeeFor($amount);
        $provisionFee = LoanScheduleCalculator::feeAmount(
            $amount,
            (float) ($loanType->provision_fee_value ?? 0),
            (string) ($loanType->provision_fee_type ?? 'nominal'),
        );
        $otherFee = LoanScheduleCalculator::feeAmount(
            $amount,
            (float) ($loanType->other_fee_value ?? 0),
            (string) ($loanType->other_fee_type ?? 'nominal'),
        );

        $totals = LoanScheduleCalculator::totals($amount, $termMonths, $interestRate);
        $amountReceived = $amount - ($adminFee + $provisionFee + $otherFee);
        $schedules = LoanScheduleCalculator::buildSchedule($amount, $termMonths, $interestRate);

        return [
            'loan_type' => [
                'id' => $loanType->id,
                'name' => $loanType->name,
                'code' => $loanType->code,
                'interest_rate' => round($interestRate, 4),
                'admin_fee' => (float) $loanType->admin_fee,
                'admin_fee_type' => (string) ($loanType->admin_fee_type ?? 'nominal'),
                'provision_fee' => $provisionFee,
                'other_fee' => $otherFee,
            ],
            'loan_details' => [
                'amount' => round($amount, 2),
                'term_months' => $termMonths,
                'interest_rate' => round($interestRate, 4),
                'admin_fee' => $adminFee,
                'provision_fee' => $provisionFee,
                'other_fee' => $otherFee,
                'total_fee' => $adminFee + $provisionFee + $otherFee,
                'amount_received' => round($amountReceived, 2),
                'monthly_principal' => round($totals['principal_per_month'], 2),
                'monthly_interest' => round($totals['interest_per_month'], 2),
                'monthly_payment' => round($totals['monthly_payment'], 2),
                'total_interest' => round($totals['total_interest'], 2),
                'total_payment' => round($totals['total_payment'], 2),
            ],
            'schedules' => $schedules,
        ];
    }

    private function resolveActiveLoanType(int $cooperativeId, int $loanTypeId): LoanType
    {
        $loanType = $this->loanRepository->findActiveType($cooperativeId, $loanTypeId);

        if (! $loanType) {
            throw LoanOperationException::notFound(
                'Jenis pinjaman tidak ditemukan atau tidak aktif',
                'loan.type_not_found',
            );
        }

        return $loanType;
    }

    private function resolveActiveBankAccount(int $memberId, int $bankAccountId): MemberBankAccount
    {
        $bankAccount = MemberBankAccount::query()
            ->where('member_id', $memberId)
            ->where('is_active', true)
            ->find($bankAccountId);

        if (! $bankAccount) {
            throw LoanOperationException::notFound(
                'Rekening bank tidak ditemukan atau tidak aktif',
                'loan.bank_account_not_found',
            );
        }

        return $bankAccount;
    }

    private function assertAmountWithinRange(float $amount, LoanType $loanType): void
    {
        if ($amount < (float) $loanType->min_amount || $amount > (float) $loanType->max_amount) {
            throw LoanOperationException::badRequest(
                'Jumlah pinjaman harus antara Rp '.number_format((float) $loanType->min_amount, 0, ',', '.')
                    .' - Rp '.number_format((float) $loanType->max_amount, 0, ',', '.'),
                'loan.amount_out_of_range',
            );
        }
    }

    private function assertTermWithinRange(int $termMonths, LoanType $loanType): void
    {
        $min = $loanType->min_term_months;
        $max = $loanType->max_term_months;

        if ($min !== null && $termMonths < $min || $max !== null && $termMonths > $max) {
            throw LoanOperationException::badRequest(
                'Jangka waktu pinjaman untuk jenis ini harus antara '.($min ?? 1).' - '.($max ?? 60).' bulan',
                'loan.term_out_of_range',
            );
        }
    }

    /**
     * Hitung ulang biaya dan total pinjaman untuk jumlah baru (bunga dan tenor tetap), memakai aturan yang sama dengan pengajuan.
     *
     * @return array{amount: float, admin_fee: float, provision_fee: float, other_fee: float, total_loan_amount: float}
     */
    public function amountDependentFields(Loan $loan, float $amount): array
    {
        $loanType = $loan->loanType;
        $totals = LoanScheduleCalculator::totals($amount, (int) $loan->term_months, (float) $loan->interest_rate);

        return [
            'amount' => $amount,
            'admin_fee' => $loanType->admin_fee_type === 'percentage' ? $loanType->adminFeeFor($amount) : (float) $loan->admin_fee,
            'provision_fee' => LoanScheduleCalculator::feeAmount($amount, (float) ($loanType->provision_fee_value ?? 0), (string) ($loanType->provision_fee_type ?? 'nominal')),
            'other_fee' => LoanScheduleCalculator::feeAmount($amount, (float) ($loanType->other_fee_value ?? 0), (string) ($loanType->other_fee_type ?? 'nominal')),
            'total_loan_amount' => $totals['total_payment'],
        ];
    }

    /**
     * Bila jenis pinjaman memakai plafon berbasis simpanan, total pinjaman berjalan anggota
     * (sisa pokok + pinjaman disetujui yang belum cair + pengajuan baru) tidak boleh melebihi
     * kelipatan total simpanannya.
     */
    public function assertWithinSavingsLimit(Member $member, float $amount, LoanType $loanType): void
    {
        if ($loanType->max_savings_multiplier === null) {
            return;
        }

        $totalSavings = (float) SavingAccount::query()
            ->where('member_id', $member->id)
            ->where('cooperative_id', $member->cooperative_id)
            ->sum('balance');

        $limit = $totalSavings * (float) $loanType->max_savings_multiplier;

        $outstanding = (float) LoanSchedule::query()
            ->where('status', '!=', 'paid')
            ->whereHas('loan', fn ($query) => $query->where('member_id', $member->id)->whereIn('status', ['active', 'defaulted']))
            ->sum('principal_amount');

        $approvedNotDisbursed = (float) Loan::query()
            ->where('member_id', $member->id)
            ->where('status', 'approved')
            ->sum('amount');

        if ($outstanding + $approvedNotDisbursed + $amount > $limit) {
            throw LoanOperationException::badRequest(
                'Total pinjaman melebihi plafon berdasarkan simpanan Anda (maksimal Rp '.number_format($limit, 0, ',', '.')
                    .', pinjaman berjalan Rp '.number_format($outstanding + $approvedNotDisbursed, 0, ',', '.').')',
                'loan.exceeds_savings_limit',
            );
        }
    }
}
