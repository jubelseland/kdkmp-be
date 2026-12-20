<?php

namespace App\Http\Controllers\Api\Saving;

use App\Exceptions\SavingOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Saving\DepositRequest;
use App\Http\Requests\Saving\IndexSavingObligationRequest;
use App\Http\Requests\Saving\IndexSavingTransactionRequest;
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
use App\Http\Resources\Saving\SavingUsableAccountResource;
use App\Repositories\Contracts\SavingRepositoryInterface;
use App\Services\SavingBalanceUsageService;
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
                'total_available_balance' => (float) $savingAccounts->sum('available_balance'),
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
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'saving.account_not_found');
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
            $user->loadMissing('cooperative');

            return $this->successResponse([
                'total_balance' => $totalBalance,
                'total_available_balance' => (float) $savingAccounts->sum('available_balance'),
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
                    'name' => $user->cooperative?->name ?? 'N/A',
                ],
            ], 'Total saldo berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil total saldo', $e);
        }
    }

    /**
     * Saldo simpanan yang boleh dipakai untuk membayar, menurut metode "Saldo simpanan" koperasi.
     * GET /api/savings/usable-balance
     */
    public function getUsableBalance(Request $request, SavingBalanceUsageService $usage): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $method = $usage->activeMethod((int) $member->cooperative_id);

            if (! $method) {
                return $this->successResponse([
                    'enabled' => false,
                    'payment_method' => null,
                    'total_usable' => 0.0,
                    'accounts' => [],
                ], 'Pembayaran dengan saldo simpanan belum diaktifkan koperasi');
            }

            $accounts = $usage->usableAccounts($member, $method);

            return $this->successResponse([
                'enabled' => true,
                'payment_method' => [
                    'id' => $method->id,
                    'name' => $method->name,
                    'scope' => $method->saving_balance_scope->value,
                    'scope_label' => $method->saving_balance_scope->label(),
                ],
                'total_usable' => (float) $accounts->sum('usable_amount'),
                'accounts' => SavingUsableAccountResource::collection($accounts)->resolve(),
            ], 'Saldo simpanan yang bisa dipakai berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil saldo simpanan yang bisa dipakai', $e);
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

            $result = $this->depositService->createPendingDeposit($member, $user, [
                ...$request->validated(),
                'transfer_proof' => $request->file('transfer_proof'),
            ]);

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
            return $this->errorResponse($e->getMessage(), 422, null, 'saving.operation_failed');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melakukan setoran', $e);
        }
    }

    /**
     * Get transaction history
     * GET /api/savings/transactions
     */
    public function getTransactions(IndexSavingTransactionRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');
            $filters = $request->filters();

            $transactions = $this->savingRepository->getPaginatedTransactions(
                (int) $member->id,
                (int) $user->cooperative_id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'transactions' => SavingTransactionListResource::collection($transactions),
                ],
                $transactions,
                'Riwayat transaksi berhasil diambil',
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

            $transaction = $this->savingRepository->findTransactionByIdAndMember(
                (int) $transactionId,
                (int) $member->id,
                (int) $user->cooperative_id,
            );

            if (! $transaction) {
                return $this->notFoundResponse('Transaksi tidak ditemukan', 'saving.transaction_not_found');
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
    public function getSavingObligations(IndexSavingObligationRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');
            $filters = $request->filters();

            $obligations = $this->savingRepository->getPaginatedObligations(
                (int) $member->id,
                (int) $user->cooperative_id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'obligations' => SavingObligationListResource::collection($obligations),
                    'summary' => [
                        'total_obligations' => $obligations->total(),
                        ...$this->savingRepository->summarizeObligations(
                            (int) $member->id,
                            (int) $user->cooperative_id,
                            $filters,
                        ),
                    ],
                ],
                $obligations,
                'Daftar tagihan wajib berhasil diambil',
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

            $obligation = $this->savingRepository->findObligationByIdAndMember(
                (int) $obligationId,
                (int) $member->id,
                (int) $user->cooperative_id,
            );

            if (! $obligation) {
                return $this->notFoundResponse('Tagihan wajib tidak ditemukan', 'saving.obligation_not_found');
            }

            $transactions = $this->savingRepository->getObligationTransactions((int) $obligation->id);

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

            $result = $this->obligationPaymentService->pay($member, $user, [
                ...$request->validated(),
                'transfer_proof' => $request->file('transfer_proof'),
            ]);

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
            return $this->errorResponse($e->getMessage(), 422, null, 'saving.operation_failed');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal melakukan pembayaran tagihan wajib', $e);
        }
    }

    private function mapSavingOperationException(SavingOperationException $e): JsonResponse
    {
        return $this->errorResponse($e->getMessage(), $e->statusCode, null, $e->errorCode);
    }
}
