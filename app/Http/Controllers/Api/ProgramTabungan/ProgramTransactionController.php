<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Helpers\NumberGenerator;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\DepositProgramTransactionRequest;
use App\Http\Resources\ProgramTabungan\ProgramTransactionResource;
use App\Models\PaymentMethod;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramTransaction;
use App\Support\PaymentGatewayApiHelper;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProgramTransactionController extends Controller
{
    use ApiResponse;

    /**
     * List semua transaksi untuk account tertentu
     * GET /api/program-accounts/{account_id}/transactions
     */
    public function index(Request $request, int $accountId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            // Verify account belongs to member
            $account = ProgramAccount::where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan');
            }

            $perPage = $request->get('per_page', 15);
            $transactionType = $request->get('transaction_type');
            $confirmationStatus = $request->get('confirmation_status');
            $startDate = $request->get('start_date');
            $endDate = $request->get('end_date');

            $query = ProgramTransaction::where('program_account_id', $account->id)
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

            $transactions = $query->paginate($perPage);

            // Calculate summary
            $allTransactions = ProgramTransaction::where('program_account_id', $account->id)
                ->where('confirmation_status', 'confirmed')
                ->get();

            $summary = [
                'total_deposits' => (float) $allTransactions->where('transaction_type', 'deposit')->sum('amount'),
                'total_withdrawals' => (float) $allTransactions->where('transaction_type', 'withdrawal')->sum('amount'),
                'total_booking' => (float) $allTransactions->where('transaction_type', 'booking')->sum('amount'),
                'total_refund' => (float) $allTransactions->where('transaction_type', 'refund')->sum('amount'),
                'pending_count' => ProgramTransaction::where('program_account_id', $account->id)
                    ->where('confirmation_status', 'pending')
                    ->count(),
            ];

            return $this->successResponse(
                [
                    'transactions' => ProgramTransactionResource::collection($transactions),
                    'summary' => $summary,
                ],
                'Daftar transaksi berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($transactions),
                ]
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

            // Verify account belongs to member
            $account = ProgramAccount::where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan');
            }

            $transaction = ProgramTransaction::where('program_account_id', $account->id)
                ->with(['paymentMethod', 'programObligation', 'processedBy:id,name'])
                ->find($id);

            if (! $transaction) {
                return $this->notFoundResponse('Transaksi tidak ditemukan');
            }

            return $this->resourceResponse(new ProgramTransactionResource($transaction), 'Detail transaksi berhasil diambil');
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

            // Verify account belongs to member
            $account = ProgramAccount::where('member_id', $member->id)
                ->where('cooperative_id', $user->cooperative_id)
                ->find($accountId);

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan');
            }

            // Verify payment method exists and is active
            $paymentMethod = PaymentMethod::where('is_active', true)
                ->find($request->payment_method_id);

            if (! $paymentMethod) {
                return $this->notFoundResponse('Metode pembayaran tidak ditemukan atau tidak aktif');
            }

            // Verify obligation (wajib diisi)
            $obligation = ProgramObligation::where('program_account_id', $account->id)
                ->find($request->program_obligation_id);

            if (! $obligation) {
                return $this->notFoundResponse('Jadwal tagihan tidak ditemukan');
            }

            // Check if obligation is already paid
            if ($obligation->status === 'paid' || $obligation->remaining_amount <= 0) {
                return $this->errorResponse('Tagihan ini sudah lunas dan tidak dapat dibayar lagi', 422);
            }

            // Validate amount tidak melebihi remaining_amount (boleh partial payment)
            if ($request->amount > $obligation->remaining_amount) {
                return $this->errorResponse('Jumlah pembayaran tidak boleh melebihi sisa tagihan. Maksimal: Rp '.number_format($obligation->remaining_amount, 0, ',', '.'), 422);
            }

            // Handle file upload
            $transferProofPath = null;
            if ($request->hasFile('transfer_proof')) {
                $file = $request->file('transfer_proof');
                $transferProofPath = $file->store('program-tabungan/transfer-proofs/'.$member->id, 's3');
            }

            // Generate reference number
            $referenceNumber = NumberGenerator::generateProgramTransactionReferenceNumber($user->cooperative_id);

            // Create transaction
            $transaction = DB::transaction(function () use (
                $user,
                $account,
                $obligation,
                $paymentMethod,
                $request,
                $referenceNumber,
                $transferProofPath
            ) {
                $transaction = ProgramTransaction::create([
                    'cooperative_id' => $user->cooperative_id,
                    'program_account_id' => $account->id,
                    'program_obligation_id' => $obligation->id,
                    'reference_number' => $referenceNumber,
                    'transaction_type' => 'deposit',
                    'amount' => $request->amount,
                    'balance_before' => $account->balance,
                    'balance_after' => $account->balance, // Will be updated after admin confirms
                    'payment_method_id' => $paymentMethod->id,
                    'transfer_proof' => $transferProofPath,
                    'confirmation_status' => 'pending',
                    'description' => $request->description ?? "Pembayaran tagihan {$obligation->period_label}",
                    'transaction_date' => Carbon::now()->format('Y-m-d'),
                ]);

                return $transaction;
            });

            $transaction->load(['paymentMethod', 'programObligation']);

            $gatewaySession = PaymentGatewayApiHelper::initiateIfAutomatic(
                $paymentMethod,
                $transaction,
                $member,
                (float) $request->amount,
                $transaction->description,
            );

            $responseData = [
                'transaction' => new ProgramTransactionResource($transaction),
                'account' => [
                    'id' => $account->id,
                    'account_number' => $account->account_number,
                    'current_balance' => (float) $account->balance,
                    'expected_balance' => (float) $account->balance + $request->amount,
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
                ? 'Pembayaran tagihan berhasil dibuat. Silakan transfer ke nomor Virtual Account berikut.'
                : 'Pembayaran tagihan sedang menunggu konfirmasi admin';

            return $this->createdResponse($responseData, $message);
        } catch (RuntimeException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat transaksi deposit', $e);
        }
    }
}
