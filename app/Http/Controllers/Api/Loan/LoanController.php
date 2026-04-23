<?php

namespace App\Http\Controllers\Api\Loan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Loan\StoreLoanRequest;
use App\Http\Requests\Loan\UpdateLoanRequest;
use App\Http\Resources\Loan\LoanResource;
use App\Models\Loan;
use App\Models\LoanType;
use App\Models\MemberBankAccount;
use App\Repositories\Contracts\LoanRepositoryInterface;
use App\Support\MediaUrl;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LoanController extends Controller
{
    protected $loanRepository;

    use ApiResponse;

    public function __construct(LoanRepositoryInterface $loanRepository)
    {
        $this->loanRepository = $loanRepository;
    }

    /**
     * Get list of loan applications (using Repository)
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $perPage = $request->get('per_page', 15);

            // Build filters array
            $filters = [];
            if ($request->has('status')) {
                $filters['status'] = $request->get('status');
            }
            if ($request->has('loan_type_id')) {
                $filters['loan_type_id'] = $request->get('loan_type_id');
            }
            if ($request->has('from_date')) {
                $filters['from_date'] = $request->get('from_date');
            }
            if ($request->has('to_date')) {
                $filters['to_date'] = $request->get('to_date');
            }

            // Use repository
            $loans = $this->loanRepository->getPaginatedByMember($member->id, $filters, $perPage);

            return $this->successResponse(
                [
                    'loans' => LoanResource::collection($loans),
                ],
                'Daftar pengajuan pinjaman berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($loans),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar pengajuan pinjaman', $e);
        }
    }

    /**
     * Get loan application detail by ID (using Repository)
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            // Use repository
            $loan = $this->loanRepository->findByIdAndMember($id, $member->id);

            if (! $loan) {
                return $this->notFoundResponse('Pengajuan pinjaman tidak ditemukan');
            }

            $data = [
                'id' => $loan->id,
                'loan_number' => $loan->loan_number,
                'loan_type' => [
                    'id' => $loan->loanType->id,
                    'name' => $loan->loanType->name,
                    'code' => $loan->loanType->code,
                    'description' => $loan->loanType->description,
                ],
                'amount' => (float) $loan->amount,
                'term_months' => $loan->term_months,
                'interest_rate' => round((float) $loan->interest_rate / 100, 4),
                'admin_fee' => (float) $loan->admin_fee,
                'total_loan_amount' => (float) $loan->total_loan_amount,
                'purpose' => $loan->purpose,
                'member_bank_account' => $loan->memberBankAccount ? [
                    'id' => $loan->memberBankAccount->id,
                    'bank_name' => $loan->memberBankAccount->bank_name,
                    'account_number' => $loan->memberBankAccount->account_number,
                    'account_holder_name' => $loan->memberBankAccount->account_holder_name,
                ] : null,
                'status' => $loan->status,
                'application_date' => $loan->application_date,
                'approval_date' => $loan->approval_date,
                'disbursement_date' => $loan->disbursement_date,
                'notes' => $loan->notes,
                'collateral_file' => $loan->collateral_file ? array_map(function ($file) {
                    return [
                        'filename' => basename($file),
                        'url' => MediaUrl::fromKey($file),
                        'path' => $file,
                    ];
                }, $loan->collateral_file) : null,
                'loan_schedules' => $loan->loanSchedules->map(function ($schedule) {
                    return [
                        'id' => $schedule->id,
                        'installment_number' => $schedule->installment_number,
                        'due_date' => $schedule->due_date->format('Y-m-d'),
                        'principal_amount' => (float) $schedule->principal_amount,
                        'interest_amount' => (float) $schedule->interest_amount,
                        'total_amount' => (float) $schedule->total_amount,
                        'status' => $schedule->status,
                        'paid_at' => $schedule->paid_at?->toISOString(),
                    ];
                }),
            ];

            return $this->successResponse($data, 'Detail pengajuan pinjaman berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail pengajuan pinjaman', $e);
        }
    }

    /**
     * Create new loan application
     */
    public function store(StoreLoanRequest $request): JsonResponse
    {
        try {
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');

            // Check if loan type exists and is active
            $loanType = LoanType::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->find($request->loan_type_id);

            if (! $loanType) {
                return $this->notFoundResponse('Jenis pinjaman tidak ditemukan atau tidak aktif');
            }

            // Validate amount range
            if ($request->amount < $loanType->min_amount || $request->amount > $loanType->max_amount) {
                return $this->errorResponse('Jumlah pinjaman harus antara Rp '.number_format($loanType->min_amount, 0, ',', '.').' - Rp '.number_format($loanType->max_amount, 0, ',', '.'), 400);
            }

            // Check if member bank account belongs to the member
            $memberBankAccount = MemberBankAccount::where('member_id', $member->id)
                ->where('is_active', true)
                ->find($request->member_bank_account_id);

            if (! $memberBankAccount) {
                return $this->notFoundResponse('Rekening bank tidak ditemukan atau tidak aktif');
            }

            // Check if member has pending loan applications
            $pendingLoan = Loan::where('member_id', $member->id)
                ->whereIn('status', ['pending', 'approved'])
                ->first();

            if ($pendingLoan) {
                return $this->errorResponse('Anda masih memiliki pengajuan pinjaman yang sedang diproses', 400);
            }

            DB::beginTransaction();

            try {
                // Generate loan number
                $loanNumber = $this->generateLoanNumber($member->cooperative_id);

                // Calculate loan details
                $interestRate = $loanType->interest_rate / 100; // Convert percentage to decimal for calculation
                $monthlyInterest = $request->amount * $interestRate;
                $monthlyPrincipal = $request->amount / $request->term_months;
                $monthlyPayment = $monthlyInterest + $monthlyPrincipal;
                $totalPayment = $monthlyPayment * $request->term_months;

                // Handle collateral file upload
                $collateralFile = null;
                if ($request->hasFile('collateral_file')) {
                    $file = $request->file('collateral_file');
                    $fileName = 'collateral_'.$loanNumber.'_'.time().'.'.$file->getClientOriginalExtension();
                    $collateralFile = $file->storeAs('loan_collaterals', $fileName, 's3');
                }

                // Create loan application using repository
                $provisionFee = $this->calculateFeeAmount(
                    (float) $request->amount,
                    (float) ($loanType->provision_fee_value ?? 0),
                    (string) ($loanType->provision_fee_type ?? 'nominal')
                );
                $otherFee = $this->calculateFeeAmount(
                    (float) $request->amount,
                    (float) ($loanType->other_fee_value ?? 0),
                    (string) ($loanType->other_fee_type ?? 'nominal')
                );
                $loan = $this->loanRepository->create([
                    'cooperative_id' => $member->cooperative_id,
                    'member_id' => $member->id,
                    'loan_type_id' => $request->loan_type_id,
                    'member_bank_account_id' => $request->member_bank_account_id,
                    'loan_number' => $loanNumber,
                    'amount' => $request->amount,
                    'term_months' => $request->term_months,
                    'interest_rate' => $loanType->interest_rate, // Store as percentage (2.0000)
                    'admin_fee' => $loanType->admin_fee,
                    'provision_fee' => $provisionFee,
                    'other_fee' => $otherFee,
                    'total_loan_amount' => $totalPayment,
                    'application_date' => now()->toDateString(),
                    'purpose' => $request->purpose,
                    'collateral_file' => $collateralFile ? [$collateralFile] : null,
                    'status' => 'pending',
                ]);

                DB::commit();

                $loan->load(['loanType', 'memberBankAccount', 'member']);

                return $this->createdResponse(new LoanResource($loan), 'Pengajuan pinjaman berhasil dibuat');
            } catch (\Exception $e) {
                DB::rollback();
                throw $e;
            }
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat pengajuan pinjaman', $e);
        }
    }

    /**
     * Update loan application
     */
    public function update(UpdateLoanRequest $request, int $id): JsonResponse
    {
        try {
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');

            $loan = Loan::where('member_id', $member->id)
                ->where('status', 'pending')
                ->find($id);

            if (! $loan) {
                return $this->notFoundResponse('Pengajuan pinjaman tidak ditemukan atau tidak dapat diubah');
            }

            DB::beginTransaction();

            try {
                // Update loan details if amount or term changed
                if ($request->has('amount') || $request->has('term_months')) {
                    $amount = $request->get('amount', $loan->amount);
                    $termMonths = $request->get('term_months', $loan->term_months);

                    // Validate amount range
                    if ($amount < $loan->loanType->min_amount || $amount > $loan->loanType->max_amount) {
                        return $this->errorResponse('Jumlah pinjaman harus antara Rp '.number_format($loan->loanType->min_amount, 0, ',', '.').' - Rp '.number_format($loan->loanType->max_amount, 0, ',', '.'), 400);
                    }

                    // Recalculate loan details
                    $interestRate = $loan->interest_rate / 100; // Convert percentage to decimal
                    $monthlyInterest = $amount * $interestRate;
                    $monthlyPrincipal = $amount / $termMonths;
                    $monthlyPayment = $monthlyInterest + $monthlyPrincipal;
                    $totalPayment = $monthlyPayment * $termMonths;

                    $loanType = $loan->loanType;
                    $provisionFee = $this->calculateFeeAmount(
                        (float) $amount,
                        (float) ($loanType->provision_fee_value ?? 0),
                        (string) ($loanType->provision_fee_type ?? 'nominal')
                    );
                    $otherFee = $this->calculateFeeAmount(
                        (float) $amount,
                        (float) ($loanType->other_fee_value ?? 0),
                        (string) ($loanType->other_fee_type ?? 'nominal')
                    );

                    $this->loanRepository->update($loan, [
                        'amount' => $amount,
                        'term_months' => $termMonths,
                        'total_loan_amount' => $totalPayment,
                        'monthly_installment' => $monthlyPayment,
                        'provision_fee' => $provisionFee,
                        'other_fee' => $otherFee,
                    ]);
                }

                // Update other fields
                $updateData = [];
                if ($request->has('purpose')) {
                    $updateData['purpose'] = $request->purpose;
                }
                if ($request->has('member_bank_account_id')) {
                    // Validate member bank account
                    $memberBankAccount = MemberBankAccount::where('member_id', $member->id)
                        ->where('is_active', true)
                        ->find($request->member_bank_account_id);

                    if (! $memberBankAccount) {
                        return $this->notFoundResponse('Rekening bank tidak ditemukan atau tidak aktif');
                    }

                    $updateData['member_bank_account_id'] = $request->member_bank_account_id;
                }

                // Handle collateral file upload
                if ($request->hasFile('collateral_file')) {
                    // Delete old file if exists
                    if ($loan->collateral_file) {
                        foreach ($loan->collateral_file as $file) {
                            Storage::disk('s3')->delete($file);
                        }
                    }

                    $file = $request->file('collateral_file');
                    $fileName = 'collateral_'.$loan->loan_number.'_'.time().'.'.$file->getClientOriginalExtension();
                    $collateralFile = $file->storeAs('loan_collaterals', $fileName, 's3');
                    $updateData['collateral_file'] = [$collateralFile];
                }

                if (! empty($updateData)) {
                    $this->loanRepository->update($loan, $updateData);
                }

                DB::commit();

                return $this->successResponse([
                    'id' => $loan->id,
                    'loan_number' => $loan->loan_number,
                    'amount' => (float) $loan->amount,
                    'term_months' => $loan->term_months,
                    'total_loan_amount' => (float) $loan->total_loan_amount,
                    'status' => $loan->status,
                    'updated_at' => $loan->updated_at?->toISOString(),
                ], 'Pengajuan pinjaman berhasil diperbarui');
            } catch (\Exception $e) {
                DB::rollback();
                throw $e;
            }
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal memperbarui pengajuan pinjaman', $e);
        }
    }

    /**
     * Cancel loan application
     */
    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $loan = Loan::where('member_id', $member->id)
                ->where('status', 'pending')
                ->find($id);

            if (! $loan) {
                return $this->notFoundResponse('Pengajuan pinjaman tidak ditemukan atau tidak dapat dibatalkan');
            }

            // Use repository to cancel
            $this->loanRepository->cancel($loan);

            return $this->successResponse([
                'id' => $loan->id,
                'loan_number' => $loan->loan_number,
                'status' => 'cancelled',
                'cancelled_at' => now()->toISOString(),
            ], 'Pengajuan pinjaman berhasil dibatalkan');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membatalkan pengajuan pinjaman', $e);
        }
    }

    /**
     * Calculate loan estimate before application
     */
    public function estimate(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            // Validate input
            $request->validate([
                'loan_type_id' => ['required', 'exists:loan_types,id'],
                'amount' => ['required', 'numeric', 'min:1'],
                'term_months' => ['required', 'integer', 'min:1', 'max:60'],
            ], [
                'loan_type_id.required' => 'Jenis pinjaman wajib dipilih',
                'loan_type_id.exists' => 'Jenis pinjaman tidak ditemukan',
                'amount.required' => 'Jumlah pinjaman wajib diisi',
                'amount.numeric' => 'Jumlah pinjaman harus berupa angka',
                'amount.min' => 'Jumlah pinjaman minimal 1',
                'term_months.required' => 'Jangka waktu pinjaman wajib diisi',
                'term_months.integer' => 'Jangka waktu pinjaman harus berupa angka bulat',
                'term_months.min' => 'Jangka waktu pinjaman minimal 1 bulan',
                'term_months.max' => 'Jangka waktu pinjaman maksimal 60 bulan',
            ]);

            // Get loan type
            $loanType = LoanType::where('cooperative_id', $member->cooperative_id)
                ->where('is_active', true)
                ->find($request->loan_type_id);

            if (! $loanType) {
                return $this->notFoundResponse('Jenis pinjaman tidak ditemukan atau tidak aktif');
            }

            // Validate amount range
            if ($request->amount < $loanType->min_amount || $request->amount > $loanType->max_amount) {
                return $this->errorResponse('Jumlah pinjaman harus antara Rp '.number_format($loanType->min_amount, 0, ',', '.').' - Rp '.number_format($loanType->max_amount, 0, ',', '.'), 400);
            }

            $amount = (float) $request->amount;
            $termMonths = (int) $request->term_months;
            $interestRate = $loanType->interest_rate; // Stored as percentage in database (e.g., 2.0000 for 2%)
            $adminFee = (float) $loanType->admin_fee;
            $provisionFee = $this->calculateFeeAmount(
                $amount,
                (float) ($loanType->provision_fee_value ?? 0),
                (string) ($loanType->provision_fee_type ?? 'nominal')
            );
            $otherFee = $this->calculateFeeAmount(
                $amount,
                (float) ($loanType->other_fee_value ?? 0),
                (string) ($loanType->other_fee_type ?? 'nominal')
            );

            // Calculate loan details (using same logic as generateSchedules in Loan model)
            // Principal per month (rounded up) - same as generateSchedules
            $principalPerMonth = ceil($amount / $termMonths);
            $remainingPrincipal = $amount - ($principalPerMonth * $termMonths);

            // Interest per month (flat rate) - same as generateSchedules
            $interestPerMonth = ($amount * $interestRate) / 100;

            // Monthly payment (using ceil for principal to match schedule calculation)
            $monthlyPayment = $principalPerMonth + $interestPerMonth;

            // Total calculations
            $totalInterest = $interestPerMonth * $termMonths;
            $totalPayment = ($principalPerMonth * $termMonths) + $remainingPrincipal + $totalInterest;

            // Amount received after admin fee deduction
            $amountReceived = $amount - ($adminFee + $provisionFee + $otherFee);

            // For display purposes, calculate average monthly principal (without ceil)
            $averageMonthlyPrincipal = $amount / $termMonths;

            $disbursementDate = now();

            $schedules = [];
            for ($i = 1; $i <= $termMonths; $i++) {
                $dueDate = $disbursementDate->copy()->addMonths($i);

                $currentPrincipal = $principalPerMonth;
                if ($i === $termMonths) {
                    $currentPrincipal += $remainingPrincipal;
                }

                $totalAmount = $currentPrincipal + $interestPerMonth;

                $schedules[] = [
                    'installment_number' => $i,
                    'due_date' => $dueDate->format('Y-m-d'),
                    'principal_amount' => round($currentPrincipal, 2),
                    'interest_amount' => round($interestPerMonth, 2),
                    'total_amount' => round($totalAmount, 2),
                ];
            }

            return $this->successResponse([
                'loan_type' => [
                    'id' => $loanType->id,
                    'name' => $loanType->name,
                    'code' => $loanType->code,
                    'interest_rate' => round($interestRate, 4),
                    'admin_fee' => $adminFee,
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
                    'amount_received' => round($amountReceived, 2), // Amount after admin fee
                    'monthly_principal' => round($principalPerMonth, 2), // Using ceil to match schedule
                    'monthly_interest' => round($interestPerMonth, 2),
                    'monthly_payment' => round($monthlyPayment, 2),
                    'total_interest' => round($totalInterest, 2),
                    'total_payment' => round($totalPayment, 2),
                ],
                'schedules' => $schedules,
            ], 'Estimasi pinjaman berhasil dihitung');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghitung estimasi pinjaman', $e);
        }
    }

    /**
     * Generate unique loan number
     */
    private function generateLoanNumber(int $cooperativeId): string
    {
        $prefix = 'LOAN';
        $date = now()->format('Ymd');
        $random = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));

        return $prefix.$date.$random;
    }

    private function calculateFeeAmount(float $principal, float $feeValue, string $feeType): float
    {
        return $feeType === 'percentage' ? ($principal * $feeValue) / 100 : $feeValue;
    }
}
