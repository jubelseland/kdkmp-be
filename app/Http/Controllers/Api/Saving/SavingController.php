<?php

namespace App\Http\Controllers\Api\Saving;

use App\Exceptions\SavingOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Saving\DepositRequest;
use App\Http\Requests\Saving\PayObligationRequest;
use App\Http\Resources\Saving\SavingAccountDetailResource;
use App\Http\Resources\Saving\SavingAccountResource;
use App\Http\Resources\Saving\SavingDepositAccountResource;
use App\Http\Resources\Saving\SavingObligationDetailResource;
use App\Http\Resources\Saving\SavingObligationListResource;
use App\Http\Resources\Saving\SavingObligationPaymentResource;
use App\Http\Resources\Saving\SavingPaymentAccountResource;
use App\Http\Resources\Saving\SavingPaymentTransactionResource;
use App\Http\Resources\Saving\SavingTransactionDetailResource;
use App\Http\Resources\Saving\SavingTransactionListResource;
use App\Http\Resources\Saving\SavingTransactionResource;
use App\Models\SavingTransaction;
use App\Repositories\Contracts\SavingRepositoryInterface;
use App\Services\SavingDepositService;
use App\Services\SavingObligationPaymentService;
use App\Support\PaymentGatewayApiHelper;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class SavingController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected SavingRepositoryInterface $savingRepository,
        protected SavingDepositService $depositService,
        protected SavingObligationPaymentService $obligationPaymentService,
    ) {}

    /**
     * Get list of saving accounts for authenticated member
     * GET /api/savings/accounts
     */
    public function getSavingAccounts(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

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
     * Get detail of specific saving account
     * GET /api/savings/accounts/{account_id}
     */
    public function getSavingAccountDetail(Request $request, $accountId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $savingAccount = $this->savingRepository->findAccountByIdAndMember($accountId, $member->id, $user->cooperative_id);

            if (! $savingAccount) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan');
            }

            return $this->successResponse(
                new SavingAccountDetailResource($savingAccount),
                'Detail rekening tabungan berhasil diambil'
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail rekening tabungan', $e);
        }
    }

    /**
     * Get total balance of all saving accounts
     * GET /api/savings/total-balance
     */
    public function getTotalBalance(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            $totalBalance = $this->savingRepository->getTotalBalance($member->id, $user->cooperative_id);
            $balanceByType = $this->savingRepository->getBalanceByType($member->id, $user->cooperative_id);
            $statistics = $this->savingRepository->getMemberStatistics($member->id, $user->cooperative_id);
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
            $member = $request->attributes->get('member');
            $user = $request->user();

            $result = $this->depositService->createPendingDeposit($request, $member, $user);

            $responseData = [
                'transaction' => new SavingTransactionResource($result['transaction']),
                'saving_account' => new SavingDepositAccountResource(
                    $result['saving_account'],
                    (float) $result['saving_account']->balance + $result['amount'],
                    $result['gateway_session']
                        ? 'Balance akan diupdate setelah pembayaran VA dikonfirmasi'
                        : 'Balance akan diupdate setelah admin mengkonfirmasi transaksi',
                ),
            ];

            $paymentPayload = PaymentGatewayApiHelper::paymentPayload($result['gateway_session']);
            if ($paymentPayload) {
                $responseData['payment'] = $paymentPayload;
            }

            $message = $result['gateway_session']
                ? 'Setoran berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
                : 'Setoran berhasil dilakukan. Menunggu konfirmasi admin.';

            return $this->createdResponse($responseData, $message);
        } catch (SavingOperationException $e) {
            return $this->mapSavingOperationException($e);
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

            $savingAccountIds = $member->savingAccounts()
                ->where('cooperative_id', $user->cooperative_id)
                ->pluck('id');

            $query = SavingTransaction::with(['savingAccount.savingType', 'paymentMethod'])
                ->whereIn('saving_account_id', $savingAccountIds)
                ->where('cooperative_id', $user->cooperative_id);

            if ($request->has('saving_account_id')) {
                $query->where('saving_account_id', $request->saving_account_id);
            }

            if ($request->filled('transaction_type')) {
                $query->where('transaction_type', $request->transaction_type);
            }

            if ($request->filled('flow')) {
                $flow = strtolower((string) $request->flow);
                if ($flow === 'withdrawal') {
                    $query->where('transaction_type', 'penarikan');
                } elseif ($flow === 'deposit') {
                    $query->where('transaction_type', '!=', 'penarikan');
                }
            }

            if ($request->filled('confirmation_status')) {
                $query->where('confirmation_status', $request->confirmation_status);
            }

            if ($request->filled('date_from')) {
                $query->where('transaction_date', '>=', $request->date_from);
            }

            if ($request->filled('date_to')) {
                $query->where('transaction_date', '<=', $request->date_to);
            }

            if ($request->filled('search')) {
                $search = trim((string) $request->search);
                $query->where(function ($builder) use ($search) {
                    $builder->where('reference_number', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('transaction_type', 'like', "%{$search}%")
                        ->orWhereHas('savingAccount', function ($accountQuery) use ($search) {
                            $accountQuery->where('account_number', 'like', "%{$search}%")
                                ->orWhereHas('savingType', function ($typeQuery) use ($search) {
                                    $typeQuery->where('name', 'like', "%{$search}%")
                                        ->orWhere('code', 'like', "%{$search}%");
                                });
                        })
                        ->orWhereHas('paymentMethod', function ($paymentQuery) use ($search) {
                            $paymentQuery->where('name', 'like', "%{$search}%");
                        });
                });
            }

            $perPage = $request->get('per_page', 15);
            $transactions = $query->orderBy('created_at', 'desc')->paginate($perPage);

            return $this->successResponse(
                [
                    'transactions' => SavingTransactionListResource::collection($transactions),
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

            if ($transaction->savingAccount->member_id !== $member->id) {
                return $this->forbiddenResponse('Transaksi tidak dapat diakses');
            }

            return $this->successResponse(
                new SavingTransactionDetailResource($transaction),
                'Detail transaksi berhasil diambil'
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail transaksi', $e);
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

            $query = $member->savingObligations()
                ->with(['savingType'])
                ->where('cooperative_id', $user->cooperative_id)
                ->where('is_release', true);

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

            $perPage = $request->get('per_page', 15);
            $obligations = $query->orderBy('period_year', 'desc')
                ->orderBy('period_month', 'desc')
                ->paginate($perPage);

            return $this->successResponse(
                [
                    'obligations' => SavingObligationListResource::collection($obligations),
                    'summary' => [
                        'total_obligations' => $obligations->total(),
                        'total_obligated_amount' => (float) $obligations->sum('obligated_amount'),
                        'total_paid_amount' => (float) $obligations->sum('paid_amount'),
                        'total_remaining_amount' => (float) $obligations->sum('remaining_amount'),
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

            $transactions = SavingTransaction::with(['paymentMethod'])
                ->where('saving_obligation_id', $obligation->id)
                ->orderBy('created_at', 'desc')
                ->get();

            return $this->successResponse(
                new SavingObligationDetailResource($obligation, $transactions),
                'Detail tagihan wajib berhasil diambil'
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail tagihan wajib', $e);
        }
    }

    /**
     * Pay saving obligation(s)
     * POST /api/savings/obligations/pay
     */
    public function paySavingObligation(PayObligationRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            $result = $this->obligationPaymentService->pay($request, $member, $user);

            $responseData = [
                'transactions' => SavingPaymentTransactionResource::collection(collect($result['transactions'])),
                'obligations' => SavingObligationPaymentResource::collection(collect($result['obligations'])),
                'saving_accounts' => SavingPaymentAccountResource::collection(collect($result['saving_accounts'])),
                'summary' => [
                    'total_obligations_paid' => count($result['obligations']),
                    'total_amount' => (float) $result['total_amount'],
                    'total_transactions' => count($result['transactions']),
                ],
            ];

            $paymentPayload = PaymentGatewayApiHelper::paymentPayload($result['gateway_session']);
            if ($paymentPayload) {
                $responseData['payment'] = $paymentPayload;
            }

            $message = $result['gateway_session']
                ? 'Pembayaran tagihan berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
                : 'Pembayaran multiple tagihan wajib berhasil dilakukan. Menunggu konfirmasi admin.';

            return $this->createdResponse($responseData, $message);
        } catch (SavingOperationException $e) {
            return $this->mapSavingOperationException($e);
        } catch (RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melakukan pembayaran tagihan wajib', $e);
        }
    }

    private function mapSavingOperationException(SavingOperationException $e): JsonResponse
    {
        if ($e->statusCode === 404) {
            return $this->notFoundResponse($e->getMessage());
        }

        return $this->errorResponse($e->getMessage(), $e->statusCode);
    }
}
