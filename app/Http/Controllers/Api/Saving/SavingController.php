<?php

namespace App\Http\Controllers\Api\Saving;

use App\Http\Controllers\Controller;
use App\Http\Requests\Saving\DepositRequest;
use App\Http\Requests\Saving\PayObligationRequest;
use App\Http\Resources\Saving\SavingAccountResource;
use App\Http\Resources\Saving\SavingTransactionResource;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Repositories\Contracts\SavingRepositoryInterface;
use App\Support\MediaUrl;
use App\Support\PaymentGatewayApiHelper;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class SavingController extends Controller
{
    protected $savingRepository;

    use ApiResponse;

    public function __construct(SavingRepositoryInterface $savingRepository)
    {
        $this->savingRepository = $savingRepository;
    }

    /**
     * Get list of saving accounts for authenticated member (using Repository)
     * GET /api/savings/accounts
     */
    public function getSavingAccounts(Request $request): JsonResponse
    {
        try {
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');
            $user = $request->user();

            // Use repository
            $savingAccounts = $this->savingRepository->getAccountsByMember($member->id, $user->cooperative_id);
            $totalBalance = $this->savingRepository->getTotalBalance($member->id, $user->cooperative_id);

            return $this->successResponse([
                'accounts' => SavingAccountResource::collection($savingAccounts),
                'total_accounts' => $savingAccounts->count(),
                'total_balance' => $totalBalance,
            ], 'Daftar rekening tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar rekening tabungan', $e);
        }
    }

    /**
     * Get detail of specific saving account (using Repository)
     * GET /api/savings/accounts/{account_id}
     */
    public function getSavingAccountDetail(Request $request, $accountId): JsonResponse
    {
        try {
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');
            $user = $request->user();

            // Use repository
            $savingAccount = $this->savingRepository->findAccountByIdAndMember($accountId, $member->id, $user->cooperative_id);

            if (! $savingAccount) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan');
            }

            // Format recent transactions
            $recentTransactions = $savingAccount->savingTransactions->map(function ($transaction) {
                return [
                    'id' => $transaction->id,
                    'reference_number' => $transaction->reference_number,
                    'transaction_type' => $transaction->transaction_type,
                    'amount' => (float) $transaction->amount,
                    'balance_after' => (float) $transaction->balance_after,
                    'confirmation_status' => $transaction->confirmation_status,
                    'description' => $transaction->description,
                    'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
                    'created_at' => $transaction->created_at?->toISOString(),
                ];
            });

            // Format response data
            $formattedAccount = [
                'id' => $savingAccount->id,
                'account_number' => $savingAccount->account_number,
                'balance' => (float) $savingAccount->balance,
                'total_deposits' => (float) $savingAccount->total_deposits,
                'total_withdrawals' => (float) $savingAccount->total_withdrawals,
                'saving_type' => [
                    'id' => $savingAccount->savingType->id,
                    'name' => $savingAccount->savingType->name,
                    'code' => $savingAccount->savingType->code,
                    'minimum_amount' => (float) $savingAccount->savingType->minimum_amount,
                    'is_mandatory' => $savingAccount->savingType->is_mandatory,
                    'is_withdrawable' => $savingAccount->savingType->is_withdrawable,
                    'description' => $savingAccount->savingType->description,
                ],
                'cooperative' => [
                    'id' => $savingAccount->cooperative->id,
                    'name' => $savingAccount->cooperative->name,
                    'legal_number' => $savingAccount->cooperative->legal_number,
                    'address' => $savingAccount->cooperative->address,
                    'phone' => $savingAccount->cooperative->phone,
                    'email' => $savingAccount->cooperative->email,
                ],
                'recent_transactions' => $recentTransactions,
                'created_at' => $savingAccount->created_at?->toISOString(),
                'updated_at' => $savingAccount->updated_at?->toISOString(),
            ];

            return $this->successResponse($formattedAccount, 'Detail rekening tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail rekening tabungan', $e);
        }
    }

    /**
     * Get total balance of all saving accounts (using Repository)
     * GET /api/savings/total-balance
     */
    public function getTotalBalance(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            // Use repository
            $totalBalance = $this->savingRepository->getTotalBalance($member->id, $user->cooperative_id);
            $balanceByType = $this->savingRepository->getBalanceByType($member->id, $user->cooperative_id);
            $statistics = $this->savingRepository->getMemberStatistics($member->id, $user->cooperative_id);

            // Get saving accounts for additional info
            $savingAccounts = $this->savingRepository->getAccountsByMember($member->id, $user->cooperative_id);

            return $this->successResponse([
                'total_balance' => $totalBalance,
                'total_deposits' => $statistics['total_deposits'],
                'total_withdrawals' => $statistics['total_withdrawals'],
                'total_accounts' => $savingAccounts->count(),
                'balance_by_type' => $balanceByType,
                'member' => [
                    'id' => $member->id,
                    'member_number' => $member->member_number,
                    'full_name' => $member->full_name,
                ],
                'cooperative' => [
                    'id' => $user->cooperative_id,
                    'name' => $user->cooperative->name ?? 'N/A',
                ],
            ], 'Total saldo berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil total saldo', $e);
        }
    }

    /**
     * Make a deposit to saving account
     * POST /api/savings/deposit
     */
    public function deposit(DepositRequest $request): JsonResponse
    {
        try {
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');
            $user = $request->user();

            // Verify saving account belongs to member using relationship (optimized)
            $savingAccount = $member->savingAccounts()
                ->with('savingType')
                ->where('id', $request->saving_account_id)
                ->where('cooperative_id', $user->cooperative_id)
                ->first();

            if (! $savingAccount) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan atau tidak dapat diakses');
            }

            // Check minimum amount for saving type
            $minimumAmount = $savingAccount->savingType->minimum_amount;
            if ($minimumAmount > 0 && $request->amount < $minimumAmount) {
                return $this->errorResponse('Jumlah setoran minimal Rp'.(float) $minimumAmount, 422);
            }

            // Generate reference number
            $referenceNumber = $this->generateTransactionReferenceNumber();

            // Handle file upload
            $transferProofPath = null;
            if ($request->hasFile('transfer_proof')) {
                $file = $request->file('transfer_proof');
                $transferProofPath = $file->store('transfer-proofs/'.$member->id, 's3');
            }

            // Create transaction using repository
            $transaction = $this->savingRepository->createDeposit([
                'cooperative_id' => $user->cooperative_id,
                'saving_account_id' => $savingAccount->id,
                'reference_number' => $referenceNumber,
                'transaction_type' => $this->getTransactionTypeFromSavingType($savingAccount->savingType->name),
                'amount' => $request->amount,
                'balance_before' => $savingAccount->balance,
                'balance_after' => $savingAccount->balance, // Same as balance_before until admin confirms
                'payment_method_id' => $request->payment_method_id,
                'transfer_proof' => $transferProofPath,
                'confirmation_status' => 'pending',
                'description' => $request->description ?? 'Setoran tabungan',
                'transaction_date' => now()->toDateString(),
            ]);

            $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod($request, (int) $user->cooperative_id);
            $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
                $paymentMethod,
                $transaction,
                $member,
                (float) $request->amount,
                $transaction->description,
            );

            $transaction->load(['savingAccount', 'paymentMethod']);

            $responseData = [
                'transaction' => new SavingTransactionResource($transaction),
                'saving_account' => [
                    'id' => $savingAccount->id,
                    'account_number' => $savingAccount->account_number,
                    'current_balance' => (float) $savingAccount->balance,
                    'expected_balance' => (float) $savingAccount->balance + $request->amount,
                    'note' => $gatewaySession
                        ? 'Balance akan diupdate setelah pembayaran VA dikonfirmasi'
                        : 'Balance akan diupdate setelah admin mengkonfirmasi transaksi',
                ],
            ];

            $paymentPayload = PaymentGatewayApiHelper::paymentPayload($gatewaySession);
            if ($paymentPayload) {
                $responseData['payment'] = $paymentPayload;
            }

            $message = $gatewaySession
                ? 'Setoran berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
                : 'Setoran berhasil dilakukan. Menunggu konfirmasi admin.';

            return $this->createdResponse($responseData, $message);
        } catch (RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melakukan setoran', $e);
        }
    }

    /**
     * Get transaction history
     * GET /api/savings/transactions
     */
    public function getTransactions(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            // Get saving accounts for this member using relationship (optimized)
            $savingAccountIds = $member->savingAccounts()
                ->where('cooperative_id', $user->cooperative_id)
                ->pluck('id');

            // Build query
            $query = SavingTransaction::with(['savingAccount.savingType', 'paymentMethod'])
                ->whereIn('saving_account_id', $savingAccountIds)
                ->where('cooperative_id', $user->cooperative_id);

            // Apply filters
            if ($request->has('saving_account_id')) {
                $query->where('saving_account_id', $request->saving_account_id);
            }

            if ($request->has('transaction_type')) {
                $query->where('transaction_type', $request->transaction_type);
            }

            if ($request->has('confirmation_status')) {
                $query->where('confirmation_status', $request->confirmation_status);
            }

            if ($request->has('date_from')) {
                $query->where('transaction_date', '>=', $request->date_from);
            }

            if ($request->has('date_to')) {
                $query->where('transaction_date', '<=', $request->date_to);
            }

            // Pagination
            $perPage = $request->get('per_page', 15);
            $transactions = $query->orderBy('created_at', 'desc')->paginate($perPage);

            // Format response
            $formattedTransactions = $transactions->map(function ($transaction) {
                return [
                    'id' => $transaction->id,
                    'reference_number' => $transaction->reference_number,
                    'transaction_type' => $transaction->transaction_type,
                    'amount' => (float) $transaction->amount,
                    'balance_after' => (float) $transaction->balance_after,
                    'confirmation_status' => $transaction->confirmation_status,
                    'description' => $transaction->description,
                    'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
                    'saving_account' => [
                        'id' => $transaction->savingAccount->id,
                        'account_number' => $transaction->savingAccount->account_number,
                        'saving_type' => [
                            'name' => $transaction->savingAccount->savingType->name,
                            'code' => $transaction->savingAccount->savingType->code,
                        ],
                    ],
                    'payment_method' => [
                        'id' => $transaction->paymentMethod->id,
                        'name' => $transaction->paymentMethod->name,
                    ],
                    'created_at' => $transaction->created_at?->toISOString(),
                ];
            });

            return $this->successResponse(
                [
                    'transactions' => $formattedTransactions,
                ],
                'Riwayat transaksi berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($transactions),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil riwayat transaksi', $e);
        }
    }

    /**
     * Get transaction detail
     * GET /api/savings/transactions/{transaction_id}
     */
    public function getTransactionDetail(Request $request, $transactionId): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            // Get transaction with related data
            $transaction = SavingTransaction::with([
                'savingAccount.savingType',
                'paymentMethod',
                'savingAccount.member',
            ])
                ->where('id', $transactionId)
                ->where('cooperative_id', $user->cooperative_id)
                ->first();

            if (! $transaction) {
                return $this->notFoundResponse('Transaksi tidak ditemukan');
            }

            // Verify transaction belongs to member
            if ($transaction->savingAccount->member_id !== $member->id) {
                return $this->forbiddenResponse('Transaksi tidak dapat diakses');
            }

            // Format response
            $formattedTransaction = [
                'id' => $transaction->id,
                'reference_number' => $transaction->reference_number,
                'transaction_type' => $transaction->transaction_type,
                'amount' => (float) $transaction->amount,
                'balance_before' => (float) $transaction->balance_before,
                'balance_after' => (float) $transaction->balance_after,
                'confirmation_status' => $transaction->confirmation_status,
                'rejection_reason' => $transaction->rejection_reason,
                'description' => $transaction->description,
                'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
                'transfer_proof_url' => MediaUrl::fromKey($transaction->transfer_proof),
                'saving_account' => [
                    'id' => $transaction->savingAccount->id,
                    'account_number' => $transaction->savingAccount->account_number,
                    'saving_type' => [
                        'id' => $transaction->savingAccount->savingType->id,
                        'name' => $transaction->savingAccount->savingType->name,
                        'code' => $transaction->savingAccount->savingType->code,
                        'description' => $transaction->savingAccount->savingType->description,
                    ],
                ],
                'payment_method' => [
                    'id' => $transaction->paymentMethod->id,
                    'name' => $transaction->paymentMethod->name,
                    'description' => $transaction->paymentMethod->description ?? null,
                ],
                'member' => [
                    'id' => $transaction->savingAccount->member->id,
                    'member_number' => $transaction->savingAccount->member->member_number,
                    'full_name' => $transaction->savingAccount->member->full_name,
                ],
                'created_at' => $transaction->created_at?->toISOString(),
                'updated_at' => $transaction->updated_at?->toISOString(),
            ];

            return $this->successResponse($formattedTransaction, 'Detail transaksi berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail transaksi', $e);
        }
    }

    /**
     * Generate unique transaction reference number
     */
    private function generateTransactionReferenceNumber(): string
    {
        // Prefix TRX
        $prefix = 'TRX';

        // Tanggal saat ini
        $date = now();
        $day = $date->format('d');      // 2 digit tanggal
        $month = $date->format('m');    // 2 digit bulan
        $year = $date->format('Y');     // 4 digit tahun

        // Generate random string 4 karakter
        $random = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));

        return $prefix.$day.$month.$year.$random;
    }

    /**
     * Get transaction type from saving type name
     */
    private function getTransactionTypeFromSavingType($savingTypeName): string
    {
        $name = strtoupper(trim($savingTypeName));

        if (strpos($name, 'POKOK') !== false) {
            return 'pokok';
        } elseif (strpos($name, 'WAJIB') !== false) {
            return 'wajib';
        } elseif (strpos($name, 'SUKARELA') !== false) {
            return 'sukarela';
        } else {
            return 'sukarela';
        }
    }

    /**
     * Get saving obligations (tagihan wajib)
     * GET /api/savings/obligations
     */
    public function getSavingObligations(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            // Build query for saving obligations using relationship (optimized)
            $query = $member->savingObligations()
                ->with(['savingType'])
                ->where('cooperative_id', $user->cooperative_id)
                ->where('is_release', true); // Only show released obligations

            // Apply filters
            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('period_year')) {
                $query->where('period_year', $request->period_year);
            }

            if ($request->has('period_month')) {
                $query->where('period_month', $request->period_month);
            }

            if ($request->has('saving_type_id')) {
                $query->where('saving_type_id', $request->saving_type_id);
            }

            // Pagination
            $perPage = $request->get('per_page', 15);
            $obligations = $query->orderBy('period_year', 'desc')
                ->orderBy('period_month', 'desc')
                ->paginate($perPage);

            // Format response
            $formattedObligations = $obligations->map(function ($obligation) {
                return [
                    'id' => $obligation->id,
                    'period_year' => $obligation->period_year,
                    'period_month' => $obligation->period_month,
                    'period_display' => $this->formatPeriod($obligation->period_year, $obligation->period_month),
                    'obligated_amount' => (float) $obligation->obligated_amount,
                    'paid_amount' => (float) $obligation->paid_amount,
                    'remaining_amount' => (float) $obligation->remaining_amount,
                    'status' => $obligation->status,
                    'paid_off_date' => $obligation->paid_off_date,
                    'saving_type' => [
                        'id' => $obligation->savingType->id,
                        'name' => $obligation->savingType->name,
                        'code' => $obligation->savingType->code,
                        'description' => $obligation->savingType->description,
                    ],
                    'created_at' => $obligation->created_at?->toISOString(),
                    'updated_at' => $obligation->updated_at?->toISOString(),
                ];
            });

            // Calculate summary
            $totalObligations = $obligations->total();
            $totalObligatedAmount = $obligations->sum('obligated_amount');
            $totalPaidAmount = $obligations->sum('paid_amount');
            $totalRemainingAmount = $obligations->sum('remaining_amount');

            return $this->successResponse(
                [
                    'obligations' => $formattedObligations,
                    'summary' => [
                        'total_obligations' => $totalObligations,
                        'total_obligated_amount' => (float) $totalObligatedAmount,
                        'total_paid_amount' => (float) $totalPaidAmount,
                        'total_remaining_amount' => (float) $totalRemainingAmount,
                    ],
                ],
                'Daftar tagihan wajib berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($obligations),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar tagihan wajib', $e);
        }
    }

    /**
     * Get saving obligation detail
     * GET /api/savings/obligations/{obligation_id}
     */
    public function getSavingObligationDetail(Request $request, $obligationId): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            // Get obligation with related data using relationship (optimized)
            $obligation = $member->savingObligations()
                ->with([
                    'savingType',
                    'member',
                ])
                ->where('id', $obligationId)
                ->where('cooperative_id', $user->cooperative_id)
                ->where('is_release', true)
                ->first();

            if (! $obligation) {
                return $this->notFoundResponse('Tagihan wajib tidak ditemukan');
            }

            // Get related transactions
            $transactions = SavingTransaction::with(['paymentMethod'])
                ->where('saving_obligation_id', $obligation->id)
                ->orderBy('created_at', 'desc')
                ->get();

            // Format response
            $formattedObligation = [
                'id' => $obligation->id,
                'period_year' => $obligation->period_year,
                'period_month' => $obligation->period_month,
                'period_display' => $this->formatPeriod($obligation->period_year, $obligation->period_month),
                'obligated_amount' => (float) $obligation->obligated_amount,
                'paid_amount' => (float) $obligation->paid_amount,
                'remaining_amount' => (float) $obligation->remaining_amount,
                'status' => $obligation->status,
                'paid_off_date' => $obligation->paid_off_date,
                'saving_type' => [
                    'id' => $obligation->savingType->id,
                    'name' => $obligation->savingType->name,
                    'code' => $obligation->savingType->code,
                    'description' => $obligation->savingType->description,
                    'is_mandatory' => $obligation->savingType->is_mandatory,
                    'is_withdrawable' => $obligation->savingType->is_withdrawable,
                ],
                'member' => [
                    'id' => $obligation->member->id,
                    'member_number' => $obligation->member->member_number,
                    'full_name' => $obligation->member->full_name,
                ],
                'transactions' => $transactions->map(function ($transaction) {
                    return [
                        'id' => $transaction->id,
                        'reference_number' => $transaction->reference_number,
                        'amount' => (float) $transaction->amount,
                        'confirmation_status' => $transaction->confirmation_status,
                        'description' => $transaction->description,
                        'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
                        'payment_method' => [
                            'id' => $transaction->paymentMethod->id,
                            'name' => $transaction->paymentMethod->name,
                        ],
                        'created_at' => $transaction->created_at?->toISOString(),
                    ];
                }),
                'created_at' => $obligation->created_at?->toISOString(),
                'updated_at' => $obligation->updated_at?->toISOString(),
            ];

            return $this->successResponse($formattedObligation, 'Detail tagihan wajib berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail tagihan wajib', $e);
        }
    }

    /**
     * Pay saving obligation(s)
     * POST /api/savings/obligations/pay
     * Supports both single and bulk payment
     */
    public function paySavingObligation(PayObligationRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            // Handle payment (works for both single and bulk)
            return $this->handlePayment($request, $member, $user);
        } catch (RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melakukan pembayaran tagihan wajib', $e);
        }
    }

    /**
     * Handle payment (works for both single and bulk)
     */
    private function handlePayment($request, $member, $user)
    {
        $obligationIds = $request->obligation_ids;

        // Get all obligations using relationship (optimized)
        $obligations = $member->savingObligations()
            ->with(['savingType'])
            ->whereIn('id', $obligationIds)
            ->where('cooperative_id', $user->cooperative_id)
            ->where('is_release', true)
            ->get();

        if ($obligations->count() !== count($obligationIds)) {
            return $this->notFoundResponse('Beberapa tagihan wajib tidak ditemukan atau tidak dapat diakses');
        }

        // Check if any obligation is already paid
        $paidObligations = $obligations->where('status', 'paid');
        if ($paidObligations->count() > 0) {
            $paidPeriods = $paidObligations->map(function ($obligation) {
                return $this->formatPeriod($obligation->period_year, $obligation->period_month);
            })->implode(', ');

            return $this->errorResponse("Tagihan wajib berikut sudah lunas: {$paidPeriods}", 422);
        }

        // Check if any obligation already has pending transactions that would cover the full amount
        foreach ($obligations as $obligation) {
            // Calculate total confirmed payments
            $confirmedPaidAmount = SavingTransaction::where('saving_obligation_id', $obligation->id)
                ->where('confirmation_status', 'confirmed')
                ->sum('amount');

            // Calculate total pending payments
            $pendingAmount = SavingTransaction::where('saving_obligation_id', $obligation->id)
                ->where('confirmation_status', 'pending')
                ->sum('amount');

            // Check if confirmed + pending already covers the obligated amount
            if (($confirmedPaidAmount + $pendingAmount) >= $obligation->obligated_amount) {
                $period = $this->formatPeriod($obligation->period_year, $obligation->period_month);

                return $this->errorResponse("Tagihan wajib {$period} sudah memiliki transaksi pembayaran yang mencukupi. Silakan tunggu konfirmasi admin atau hubungi admin jika ada kesalahan.", 422);
            }
        }

        // Group obligations by saving type
        $obligationsBySavingType = $obligations->groupBy('saving_type_id');

        $transactions = [];
        $updatedObligations = [];
        $updatedSavingAccounts = [];

        // Handle file upload
        $transferProofPath = null;
        if ($request->hasFile('transfer_proof')) {
            $file = $request->file('transfer_proof');
            $transferProofPath = $file->store('transfer-proofs/'.$member->id, 's3');
        }

        foreach ($obligationsBySavingType as $savingTypeId => $typeObligations) {
            // Get saving account for this saving type
            $savingAccount = SavingAccount::where('member_id', $member->id)
                ->where('saving_type_id', $savingTypeId)
                ->where('cooperative_id', $user->cooperative_id)
                ->first();

            if (! $savingAccount) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan untuk salah satu jenis tabungan');
            }

            $totalAmount = 0;
            $balanceBefore = $savingAccount->balance;

            foreach ($typeObligations as $obligation) {
                // Pay full remaining amount for each obligation
                $paymentAmount = $obligation->remaining_amount;
                $totalAmount += $paymentAmount;

                // Generate reference number
                $referenceNumber = $this->generateTransactionReferenceNumber();

                // Create transaction
                $transaction = SavingTransaction::create([
                    'cooperative_id' => $user->cooperative_id,
                    'saving_account_id' => $savingAccount->id,
                    'saving_obligation_id' => $obligation->id,
                    'reference_number' => $referenceNumber,
                    'transaction_type' => $this->getTransactionTypeFromSavingType($obligation->savingType->name),
                    'amount' => $paymentAmount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceBefore, // Same as balance_before until admin confirms
                    'payment_method_id' => $request->payment_method_id,
                    'transfer_proof' => $transferProofPath,
                    'confirmation_status' => 'pending',
                    'description' => $request->description ?? 'Pembayaran tagihan wajib',
                    'transaction_date' => now()->toDateString(),
                ]);

                $transactions[] = $transaction;

                $updatedObligations[] = $obligation;
            }

            // Don't update saving account balance until admin confirms transaction
            // Balance will be updated when transaction is confirmed

            $updatedSavingAccounts[] = $savingAccount;
        }

        // Format response
        $formattedTransactions = collect($transactions)->map(function ($transaction) {
            return [
                'id' => $transaction->id,
                'reference_number' => $transaction->reference_number,
                'amount' => (float) $transaction->amount,
                'confirmation_status' => $transaction->confirmation_status,
                'description' => $transaction->description,
                'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
                'created_at' => $transaction->created_at?->toISOString(),
            ];
        });

        $formattedObligations = collect($updatedObligations)->map(function ($obligation) {
            return [
                'id' => $obligation->id,
                'period_display' => $this->formatPeriod($obligation->period_year, $obligation->period_month),
                'paid_amount' => (float) $obligation->paid_amount,
                'remaining_amount' => (float) $obligation->remaining_amount,
                'status' => $obligation->status, // Will be 'pending' until admin confirms
                'paid_off_date' => $obligation->paid_off_date, // Will be null until confirmed
            ];
        });

        $formattedSavingAccounts = collect($updatedSavingAccounts)->map(function ($account) {
            return [
                'id' => $account->id,
                'account_number' => $account->account_number,
                'current_balance' => (float) $account->balance, // Current balance (not updated yet)
                'note' => 'Balance akan diupdate setelah admin mengkonfirmasi transaksi',
            ];
        });

        $totalPaidAmount = collect($transactions)->sum('amount');

        $paymentMethod = PaymentGatewayApiHelper::resolvePaymentMethod($request, (int) $user->cooperative_id);
        $gatewaySession = null;

        if ($paymentMethod->isAutomatic()) {
            if (count($transactions) === 0) {
                return $this->errorResponse('Tidak ada transaksi yang dapat dibayar.', 422);
            }

            $primaryTransaction = $transactions[0];
            $siblingIds = collect($transactions)
                ->pluck('id')
                ->reject(fn ($id) => $id === $primaryTransaction->id)
                ->values()
                ->all();

            $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
                $paymentMethod,
                $primaryTransaction,
                $member,
                (float) $totalPaidAmount,
                $request->description ?? 'Pembayaran tagihan wajib',
            );

            if ($gatewaySession && $siblingIds !== []) {
                $gatewaySession->update([
                    'request_payload' => array_merge($gatewaySession->request_payload ?? [], [
                        'sibling_payable_ids' => $siblingIds,
                    ]),
                ]);
            }
        }

        $responseData = [
            'transactions' => $formattedTransactions,
            'obligations' => $formattedObligations,
            'saving_accounts' => $formattedSavingAccounts,
            'summary' => [
                'total_obligations_paid' => count($updatedObligations),
                'total_amount' => (float) $totalPaidAmount,
                'total_transactions' => count($transactions),
            ],
        ];

        $paymentPayload = PaymentGatewayApiHelper::paymentPayload($gatewaySession);
        if ($paymentPayload) {
            $responseData['payment'] = $paymentPayload;
        }

        $message = $gatewaySession
            ? 'Pembayaran tagihan berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
            : 'Pembayaran multiple tagihan wajib berhasil dilakukan. Menunggu konfirmasi admin.';

        return $this->createdResponse($responseData, $message);
    }

    /**
     * Format period display
     */
    private function formatPeriod($year, $month): string
    {
        $monthNames = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        return $monthNames[$month].' '.$year;
    }
}
