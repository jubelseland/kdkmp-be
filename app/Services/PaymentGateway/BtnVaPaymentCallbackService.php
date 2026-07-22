<?php

declare(strict_types=1);

namespace App\Services\PaymentGateway;

use App\Data\BtnVaCallbackResult;
use App\Helpers\Money;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewaySession;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

class BtnVaPaymentCallbackService
{
    private const REQUIRED_FIELDS = [
        'partnerServiceId',
        'customerNo',
        'virtualAccountNo',
        'trxId',
        'paymentRequestId',
        'paidAmount',
    ];

    public function __construct(
        private readonly PaymentGatewayProcessor $processor,
    ) {}

    /**
     * Process BTN SNAP VA payment notification payload.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data): BtnVaCallbackResult
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (! isset($data[$field])) {
                return new BtnVaCallbackResult(400, [
                    'responseCode' => '4002501',
                    'responseMessage' => "Missing required field: {$field}",
                ]);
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
            return $this->successResult(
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

                return $this->successResult(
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

            return new BtnVaCallbackResult(404, [
                'responseCode' => '4042512',
                'responseMessage' => 'Bill not found',
            ]);
        }

        if (! $this->matchesSession($session, $customerNo, $currency, $paidAmount)) {
            Log::warning('BTN VA Callback - Session mismatch', [
                'session_id' => $session->id,
                'customer_no' => $customerNo,
                'currency' => $currency,
                'paid_amount' => $paidAmount,
            ]);

            return new BtnVaCallbackResult(400, [
                'responseCode' => '4002500',
                'responseMessage' => 'Invalid bill data',
            ]);
        }

        $result = $this->processor->processPaidSession($session, $paidAmount, $data);

        if (! ($result['success'] ?? false)) {
            return new BtnVaCallbackResult(500, [
                'responseCode' => '5002500',
                'responseMessage' => $result['error'] ?? 'Failed to process payment',
            ]);
        }

        $this->recordCallbackEvent($paymentRequestId, $trxId, $session->id, $data);

        return $this->successResult(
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
    private function successResult(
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
    ): BtnVaCallbackResult {
        $formattedAmount = Money::formatBtnAmount($paidAmount);

        return new BtnVaCallbackResult(200, [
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
