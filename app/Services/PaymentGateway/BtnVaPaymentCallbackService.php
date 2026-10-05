<?php

declare(strict_types=1);

namespace App\Services\PaymentGateway;

use App\Data\BtnVaCallbackResult;
use App\Helpers\Money;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewaySession;
use Illuminate\Support\Facades\DB;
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
        return DB::transaction(
            fn (): BtnVaCallbackResult => $this->handleWithinTransaction($data),
            attempts: 3,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleWithinTransaction(array $data): BtnVaCallbackResult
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
        $paidAmount = (string) ($data['paidAmount']['value'] ?? '');
        $currency = (string) ($data['paidAmount']['currency'] ?? 'IDR');
        $trxDateTime = $data['trxDateTime'] ?? now()->toIso8601String();
        $referenceNo = $data['referenceNo'] ?? null;
        $journalNum = $data['journalNum'] ?? null;
        $customerNo = (string) $data['customerNo'];
        $partnerServiceId = (string) $data['partnerServiceId'];

        $existingEvent = PaymentGatewayCallbackEvent::query()
            ->where('provider', 'btn')
            ->where('payment_request_id', $paymentRequestId)
            ->first();

        if ($existingEvent) {
            if (! $this->eventMatches($existingEvent, $data)) {
                Log::warning('BTN VA Callback - Conflicting paymentRequestId', [
                    'payment_request_id' => $paymentRequestId,
                ]);

                return new BtnVaCallbackResult(409, [
                    'responseCode' => '4092500',
                    'responseMessage' => 'Conflicting payment request',
                ]);
            }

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

        if (! $this->matchesSession(
            $session,
            $partnerServiceId,
            $customerNo,
            $virtualAccountNo,
            $trxId,
            $currency,
            $paidAmount,
        )) {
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

        if (! $this->recordCallbackEvent($paymentRequestId, $trxId, $session->id, $data)) {
            $event = PaymentGatewayCallbackEvent::query()
                ->where('provider', 'btn')
                ->where('payment_request_id', $paymentRequestId)
                ->first();

            return $event && $this->eventMatches($event, $data)
                ? $this->successResult($data, $paidAmount, $currency, $trxDateTime, $referenceNo, $journalNum, $customerNo, $trxId, $paymentRequestId, $virtualAccountNo)
                : new BtnVaCallbackResult(409, [
                    'responseCode' => '4092500',
                    'responseMessage' => 'Conflicting payment request',
                ]);
        }

        $result = $this->processor->processPaidSession($session, $paidAmount, $data);

        if (! ($result['success'] ?? false)) {
            PaymentGatewayCallbackEvent::query()
                ->where('provider', 'btn')
                ->where('payment_request_id', $paymentRequestId)
                ->delete();

            return new BtnVaCallbackResult(500, [
                'responseCode' => '5002500',
                'responseMessage' => $result['error'] ?? 'Failed to process payment',
            ]);
        }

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
                ->lockForUpdate()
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
            ->lockForUpdate()
            ->get();

        if ($byVa->count() === 1) {
            return $byVa->first();
        }

        return null;
    }

    private function matchesSession(
        PaymentGatewaySession $session,
        string $partnerServiceId,
        string $customerNo,
        string $virtualAccountNo,
        string $trxId,
        string $currency,
        string $paidAmount,
    ): bool {
        if (trim((string) $session->partner_service_id) !== trim($partnerServiceId)
            || trim((string) $session->external_order_id) !== trim($virtualAccountNo)
            || trim((string) $session->external_trx_id) !== trim($trxId)) {
            return false;
        }

        if ($session->customer_no && trim($session->customer_no) !== trim($customerNo)) {
            return false;
        }

        if (strtoupper($session->currency) !== strtoupper($currency)) {
            return false;
        }

        return Money::amountsMatch($session->amount, $paidAmount);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function eventMatches(PaymentGatewayCallbackEvent $event, array $data): bool
    {
        $payload = $event->payload ?? [];

        return (string) data_get($payload, 'trxId') === (string) data_get($data, 'trxId')
            && (string) data_get($payload, 'virtualAccountNo') === (string) data_get($data, 'virtualAccountNo')
            && (string) data_get($payload, 'paidAmount.value') === (string) data_get($data, 'paidAmount.value')
            && (string) data_get($payload, 'paidAmount.currency') === (string) data_get($data, 'paidAmount.currency');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordCallbackEvent(
        string $paymentRequestId,
        string $trxId,
        ?int $sessionId,
        array $payload,
    ): bool {
        return PaymentGatewayCallbackEvent::query()->insertOrIgnore([
            'provider' => 'btn',
            'payment_request_id' => $paymentRequestId,
            'external_trx_id' => $trxId,
            'payment_gateway_session_id' => $sessionId,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function successResult(
        array $data,
        string $paidAmount,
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
