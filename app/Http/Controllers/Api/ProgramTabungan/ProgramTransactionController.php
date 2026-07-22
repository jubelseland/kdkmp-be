<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Exceptions\ProgramOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\DepositProgramTransactionRequest;
use App\Http\Requests\ProgramTabungan\IndexProgramTransactionRequest;
use App\Http\Resources\ProgramTabungan\ProgramDepositAccountResource;
use App\Http\Resources\ProgramTabungan\ProgramTransactionDetailResource;
use App\Http\Resources\ProgramTabungan\ProgramTransactionListResource;
use App\Repositories\Contracts\ProgramRepositoryInterface;
use App\Services\ProgramDepositService;
use App\Support\PaymentGatewayApiHelper;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ProgramTransactionController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ProgramDepositService $depositService,
        private readonly ProgramRepositoryInterface $programRepository,
    ) {}

    public function index(IndexProgramTransactionRequest $request, int $accountId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $account = $this->programRepository->findAccountForMember(
                $accountId,
                (int) $member->id,
                (int) $user->cooperative_id,
                'basic',
            );

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $filters = $request->filters();
            $transactions = $this->programRepository->paginateAccountTransactions(
                (int) $account->id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'transactions' => ProgramTransactionListResource::collection($transactions),
                    'summary' => $this->programRepository->transactionSummary((int) $account->id),
                ],
                $transactions,
                'Daftar transaksi berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar transaksi', $e);
        }
    }

    public function show(Request $request, int $accountId, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $account = $this->programRepository->findAccountForMember(
                $accountId,
                (int) $member->id,
                (int) $user->cooperative_id,
                'basic',
            );

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $transaction = $this->programRepository->findAccountTransaction((int) $account->id, $id);

            if (! $transaction) {
                return $this->notFoundResponse('Transaksi tidak ditemukan', 'program.transaction_not_found');
            }

            return $this->resourceResponse(
                new ProgramTransactionDetailResource($transaction),
                'Detail transaksi berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail transaksi', $e);
        }
    }

    public function deposit(DepositProgramTransactionRequest $request, int $accountId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $result = $this->depositService->createPendingDeposit($member, $user, $accountId, [
                ...$request->validated(),
                'transfer_proof' => $request->file('transfer_proof'),
            ]);

            $note = $result['gateway_session']
                ? 'Balance akan diupdate setelah pembayaran VA dikonfirmasi'
                : 'Balance akan diupdate setelah admin mengkonfirmasi transaksi';

            $responseData = [
                'transaction' => new ProgramTransactionDetailResource($result['transaction']),
                'account' => new ProgramDepositAccountResource(
                    $result['account'],
                    (float) $result['account']->balance + $result['amount'],
                    $note,
                ),
            ];

            $paymentPayload = PaymentGatewayApiHelper::paymentPayload($result['gateway_session']);
            if ($paymentPayload) {
                $responseData['payment'] = $paymentPayload;
            }

            $message = $result['gateway_session']
                ? 'Pembayaran tagihan berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
                : 'Pembayaran tagihan sedang menunggu konfirmasi admin';

            return $this->createdResponse($responseData, $message);
        } catch (ProgramOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, null, $e->errorCode);
        } catch (RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422, null, 'program.operation_failed');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat transaksi deposit', $e);
        }
    }
}
