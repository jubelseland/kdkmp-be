<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Exceptions\ProgramOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\DepositProgramTransactionRequest;
use App\Http\Resources\ProgramTabungan\ProgramDepositAccountResource;
use App\Http\Resources\ProgramTabungan\ProgramTransactionDetailResource;
use App\Http\Resources\ProgramTabungan\ProgramTransactionListResource;
use App\Models\ProgramAccount;
use App\Models\ProgramTransaction;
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
    ) {}

    /**
     * List semua transaksi untuk account tertentu
     * GET /api/program-accounts/{account_id}/transactions
     */
    public function index(Request $request, int $accountId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $account = ProgramAccount::query()
                ->where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $perPage = $request->get('per_page', 15);
            $transactionType = $request->get('transaction_type');
            $confirmationStatus = $request->get('confirmation_status');
            $startDate = $request->get('start_date');
            $endDate = $request->get('end_date');
            $search = $request->get('search');

            $query = ProgramTransaction::query()
                ->where('program_account_id', $account->id)
                ->with(['paymentMethod:id,name', 'programObligation:id,installment_number,period_year,period_month'])
                ->orderByDesc('transaction_date')
                ->orderByDesc('created_at');

            if ($transactionType) {
                $query->where('transaction_type', $transactionType);
            }

            if ($confirmationStatus) {
                $query->where('confirmation_status', $confirmationStatus);
            }

            if ($startDate) {
                $query->where('transaction_date', '>=', $startDate);
            }

            if ($endDate) {
                $query->where('transaction_date', '<=', $endDate);
            }

            if ($search) {
                $query->where(function ($builder) use ($search) {
                    $builder->where('reference_number', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $transactions = $query->paginate($perPage);

            $aggregates = ProgramTransaction::query()
                ->where('program_account_id', $account->id)
                ->where('confirmation_status', 'confirmed')
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN transaction_type = 'deposit' THEN amount ELSE 0 END), 0) as total_deposits,
                    COALESCE(SUM(CASE WHEN transaction_type = 'withdrawal' THEN amount ELSE 0 END), 0) as total_withdrawals,
                    COALESCE(SUM(CASE WHEN transaction_type = 'booking' THEN amount ELSE 0 END), 0) as total_booking,
                    COALESCE(SUM(CASE WHEN transaction_type = 'refund' THEN amount ELSE 0 END), 0) as total_refund
                ")
                ->first();

            $summary = [
                'total_deposits' => (float) ($aggregates->total_deposits ?? 0),
                'total_withdrawals' => (float) ($aggregates->total_withdrawals ?? 0),
                'total_booking' => (float) ($aggregates->total_booking ?? 0),
                'total_refund' => (float) ($aggregates->total_refund ?? 0),
                'pending_count' => ProgramTransaction::query()
                    ->where('program_account_id', $account->id)
                    ->where('confirmation_status', 'pending')
                    ->count(),
            ];

            return $this->paginatedSuccessResponse(
                [
                    'transactions' => ProgramTransactionListResource::collection($transactions),
                    'summary' => $summary,
                ],
                $transactions,
                'Daftar transaksi berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar transaksi', $e);
        }
    }

    /**
     * Detail transaksi tertentu
     * GET /api/program-accounts/{account_id}/transactions/{id}
     */
    public function show(Request $request, int $accountId, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $account = ProgramAccount::query()
                ->where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $transaction = ProgramTransaction::query()
                ->where('program_account_id', $account->id)
                ->with(['paymentMethod', 'programObligation', 'processedBy:id,name'])
                ->find($id);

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

    /**
     * Create deposit transaction (Bayar Tagihan)
     * POST /api/program-accounts/{account_id}/transactions/deposit
     */
    public function deposit(DepositProgramTransactionRequest $request, int $accountId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $result = $this->depositService->createPendingDeposit($request, $member, $user, $accountId);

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
            return $this->mapProgramOperationException($e);
        } catch (RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422, null, 'program.operation_failed');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat transaksi deposit', $e);
        }
    }

    private function mapProgramOperationException(ProgramOperationException $e): JsonResponse
    {
        return $this->errorResponse($e->getMessage(), $e->statusCode, null, $e->errorCode);
    }
}
