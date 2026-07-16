<?php

namespace App\Http\Controllers\Api;

use App\Helpers\Money;
use App\Http\Controllers\Controller;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewaySession;
use App\Services\PaymentGateway\PaymentGatewayProcessor;
use App\Support\BtnSignatureVerifier;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentGatewayCallbackController extends Controller
{
    public function __construct(
        protected PaymentGatewayProcessor $processor,
    ) {}

    /**
     * Handle BTN SNAP VA payment notification.
     * POST /api/snap/v1/transfer-va/payment
     */
    public function handleBtnVaPayment(Request $request): JsonResponse
    {
        Log::info('BTN VA Payment Callback Received', [
            'headers' => $request->headers->all(),
            'body' => $request->all(),
        ]);

        if (config('services.btn.is_production', false) && ! BtnSignatureVerifier::verifyVaPaymentCallback($request)) {
            Log::warning('BTN VA Callback - Invalid Signature');

            return response()->json([
                'responseCode' => '4012501',
                'responseMessage' => 'Invalid Signature',
            ], 401);
        }

        $data = $request->all();
        $requiredFields = [
            'partnerServiceId',
            'customerNo',
            'virtualAccountNo',
            'trxId',
            'paymentRequestId',
            'paidAmount',
        ];

        foreach ($requiredFields as $field) {
            if (! isset($data[$field])) {
                return response()->json([
                    'responseCode' => '4002501',
                    'responseMessage' => "Missing required field: {$field}",
                ], 400);
            }
        }

        $virtualAccountNo = (string) $data['virtualAccountNo'];
        $trxId = (string) $data['trxId'];
        $paymentRequestId = (string) $data['paymentRequestId'];
        $paidAmount = (float) ($data['paidAmount']['value'] ?? 0);
        $currency = (string) ($data['paidAmount']['currency'] ?? 'IDR');
        $trxDateTime = $data['trxDateTime'] ?? now()->toIso8601String();
        $referenceNo = $data['referenceNo'] ?? null;
        $journalNum = $data['journalNum'] ?? null;
        $customerNo = (string) $data['customerNo'];

        $existingEvent = PaymentGatewayCallbackEvent::query()
            ->where('provider', 'btn')
            ->where('payment_request_id', $paymentRequestId)
            ->first();

        if ($existingEvent) {
            return $this->btnSuccessResponse(
                $data,
                $paidAmount,
                $currency,
                $trxDateTime,
                $referenceNo,
                $journalNum,
                $customerNo,
                $trxId,
                $paymentRequestId,
                $virtualAccountNo,
            );
        }

        $session = $this->resolveSession($trxId, $virtualAccountNo);

        if (! $session) {
            $paidSession = PaymentGatewaySession::query()
                ->where('provider', 'btn')
                ->where('channel', 'virtual_account')
                ->where('status', PaymentGatewaySession::STATUS_PAID)
                ->where(function ($query) use ($trxId, $virtualAccountNo): void {
                    $query->where('external_trx_id', $trxId)
                        ->orWhere('external_order_id', $virtualAccountNo);
                })
                ->latest('id')
                ->first();

            if ($paidSession) {
                $this->recordCallbackEvent($paymentRequestId, $trxId, $paidSession->id, $data);

                return $this->btnSuccessResponse(
                    $data,
                    $paidAmount,
                    $currency,
                    $trxDateTime,
                    $referenceNo,
                    $journalNum,
                    $customerNo,
                    $trxId,
                    $paymentRequestId,
                    $virtualAccountNo,
                );
            }

            Log::error('BTN VA Callback - Session not found', [
                'va_number' => $virtualAccountNo,
                'trx_id' => $trxId,
            ]);

            return response()->json([
                'responseCode' => '4042512',
                'responseMessage' => 'Bill not found',
            ], 404);
        }

        if (! $this->matchesSession($session, $customerNo, $currency, $paidAmount)) {
            Log::warning('BTN VA Callback - Session mismatch', [
                'session_id' => $session->id,
                'customer_no' => $customerNo,
                'currency' => $currency,
                'paid_amount' => $paidAmount,
            ]);

            return response()->json([
                'responseCode' => '4002500',
                'responseMessage' => 'Invalid bill data',
            ], 400);
        }

        $result = $this->processor->processPaidSession($session, $paidAmount, $data);

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'responseCode' => '5002500',
                'responseMessage' => $result['error'] ?? 'Failed to process payment',
            ], 500);
        }

        $this->recordCallbackEvent($paymentRequestId, $trxId, $session->id, $data);

        return $this->btnSuccessResponse(
            $data,
            $paidAmount,
            $currency,
            $trxDateTime,
            $referenceNo,
            $journalNum,
            $customerNo,
            $trxId,
            $paymentRequestId,
            $virtualAccountNo,
        );
    }

    private function resolveSession(string $trxId, string $virtualAccountNo): ?PaymentGatewaySession
    {
        if ($trxId !== '') {
            $byTrx = PaymentGatewaySession::query()
                ->pending()
                ->where('provider', 'btn')
                ->where('channel', 'virtual_account')
                ->where('external_trx_id', $trxId)
                ->first();

            if ($byTrx) {
                return $byTrx;
            }
        }

        $byVa = PaymentGatewaySession::query()
            ->pending()
            ->where('provider', 'btn')
            ->where('channel', 'virtual_account')
            ->where('external_order_id', $virtualAccountNo)
            ->orderBy('id')
            ->get();

        if ($byVa->count() === 1) {
            return $byVa->first();
        }

        return null;
    }

    private function matchesSession(
        PaymentGatewaySession $session,
        string $customerNo,
        string $currency,
        float $paidAmount,
    ): bool {
        if ($session->customer_no && trim($session->customer_no) !== trim($customerNo)) {
            return false;
        }

        if (strtoupper($session->currency) !== strtoupper($currency)) {
            return false;
        }

        $amountDiff = abs((float) $session->amount - $paidAmount);

        return $amountDiff <= 1;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordCallbackEvent(
        string $paymentRequestId,
        string $trxId,
        ?int $sessionId,
        array $payload,
    ): void {
        try {
            PaymentGatewayCallbackEvent::query()->create([
                'provider' => 'btn',
                'payment_request_id' => $paymentRequestId,
                'external_trx_id' => $trxId,
                'payment_gateway_session_id' => $sessionId,
                'payload' => $payload,
            ]);
        } catch (QueryException $e) {
            Log::info('BTN VA Callback - Duplicate paymentRequestId ignored', [
                'payment_request_id' => $paymentRequestId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function btnSuccessResponse(
        array $data,
        float $paidAmount,
        string $currency,
        mixed $trxDateTime,
        mixed $referenceNo,
        mixed $journalNum,
        string $customerNo,
        string $trxId,
        string $paymentRequestId,
        string $virtualAccountNo,
    ): JsonResponse {
        $formattedAmount = Money::formatBtnAmount($paidAmount);

        return response()->json([
            'responseCode' => '2002500',
            'responseMessage' => 'Successful',
            'virtualAccountData' => [
                'paymentFlagStatus' => '00',
                'paymentFlagReason' => [
                    'english' => 'Success',
                    'indonesia' => 'Sukses',
                ],
                'partnerServiceId' => $data['partnerServiceId'],
                'customerNo' => $customerNo,
                'virtualAccountNo' => $virtualAccountNo,
                'virtualAccountName' => $data['virtualAccountName'] ?? 'Customer',
                'trxId' => $trxId,
                'paymentRequestId' => $paymentRequestId,
                'paidAmount' => [
                    'value' => $formattedAmount,
                    'currency' => $currency,
                ],
                'totalAmount' => [
                    'value' => $formattedAmount,
                    'currency' => $currency,
                ],
                'trxDateTime' => $trxDateTime,
                'referenceNo' => $referenceNo ?? $trxId,
                'journalNum' => $journalNum ?? '',
                'flagAdvise' => 'N',
                'billDetails' => [
                    [
                        'billName' => $data['virtualAccountName'] ?? 'Customer',
                    ],
                ],
                'freeTexts' => [],
            ],
            'additionalInfo' => (object) [],
        ]);
    }
}
