<?php

declare(strict_types=1);

namespace App\Services\PaymentGateway;

use App\Data\BtnVaCallbackResult;
use App\Helpers\Money;
use App\Models\PaymentGatewayCallbackEvent;
use App\Models\PaymentGatewaySession;
use App\Models\SavingTransaction;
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
            $endedSession = $this->resolveEndedSession($trxId);

            if ($endedSession) {
                return $this->handleLatePayment(
                    $endedSession,
                    $data,
                    $partnerServiceId,
                    $customerNo,
                    $virtualAccountNo,
                    $trxId,
                    $currency,
                    $paidAmount,
                    $paymentRequestId,
                    $trxDateTime,
                    $referenceNo,
                    $journalNum,
                );
            }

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
                $isRecorded = $this->recordCallbackEvent($paymentRequestId, $trxId, $paidSession->id, $data, $paidSession->cooperative_id);

                if ($isRecorded && (string) $paidSession->external_trx_id !== $trxId) {
                    PaymentGatewayCallbackEvent::query()
                        ->where('provider', 'btn')
                        ->where('payment_request_id', $paymentRequestId)
                        ->update([
                            'review_status' => PaymentGatewayCallbackEvent::REVIEW_PENDING,
                            'review_reason' => 'Pembayaran ke VA yang tagihannya sudah lunas dengan trxId berbeda (trxId tidak dikenal).',
                            'updated_at' => now(),
                        ]);

                    Log::warning('BTN VA Callback - Unknown trxId on paid VA needs review', [
                        'session_id' => $paidSession->id,
                        'trx_id' => $trxId,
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

        // Ditolak/dibatalkan admin saat VA masih aktif: uang sudah diterima, jadi jangan diabaikan atau dikonfirmasi otomatis.
        $declinedStatus = $this->declinedSavingStatus($session);

        if ($declinedStatus !== null) {
            $this->flagForReview($paymentRequestId, $session, $data, sprintf(
                'Pembayaran diterima, tetapi transaksi simpanan sudah %s.',
                $declinedStatus === 'rejected' ? 'ditolak' : 'dibatalkan',
            ), 'paid_after_rejection');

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

    /**
     * Session yang sudah berakhir (expired/failed) untuk trxId ini: callback-nya datang terlambat.
     */
    private function resolveEndedSession(string $trxId): ?PaymentGatewaySession
    {
        if ($trxId === '') {
            return null;
        }

        return PaymentGatewaySession::query()
            ->where('provider', 'btn')
            ->where('channel', 'virtual_account')
            ->whereIn('status', [PaymentGatewaySession::STATUS_EXPIRED, PaymentGatewaySession::STATUS_FAILED])
            ->where('external_trx_id', $trxId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Uang sudah diterima BTN untuk VA yang di sistem sudah berakhir. Transaksi yang masih pending di-settle;
     * selain itu pembayaran tetap diakui ke BTN dan dimasukkan ke antrean tinjau admin.
     *
     * @param  array<string, mixed>  $data
     */
    private function handleLatePayment(
        PaymentGatewaySession $session,
        array $data,
        string $partnerServiceId,
        string $customerNo,
        string $virtualAccountNo,
        string $trxId,
        string $currency,
        string $paidAmount,
        string $paymentRequestId,
        mixed $trxDateTime,
        mixed $referenceNo,
        mixed $journalNum,
    ): BtnVaCallbackResult {
        $success = fn (): BtnVaCallbackResult => $this->successResult(
            $data, $paidAmount, $currency, $trxDateTime, $referenceNo, $journalNum, $customerNo, $trxId, $paymentRequestId, $virtualAccountNo,
        );

        if (! $this->matchesSession($session, $partnerServiceId, $customerNo, $virtualAccountNo, $trxId, $currency, $paidAmount)) {
            Log::warning('BTN VA Callback - Late payment mismatch', ['session_id' => $session->id]);

            return new BtnVaCallbackResult(400, [
                'responseCode' => '4002500',
                'responseMessage' => 'Invalid bill data',
            ]);
        }

        if (! $this->recordCallbackEvent($paymentRequestId, $trxId, $session->id, $data, $session->cooperative_id)) {
            $event = PaymentGatewayCallbackEvent::query()
                ->where('provider', 'btn')
                ->where('payment_request_id', $paymentRequestId)
                ->first();

            return $event && $this->eventMatches($event, $data)
                ? $success()
                : new BtnVaCallbackResult(409, [
                    'responseCode' => '4092500',
                    'responseMessage' => 'Conflicting payment request',
                ]);
        }

        $gatewayService = app(PaymentGatewayService::class);
        $payable = $session->payable;

        if ($gatewayService->isPayableAwaitingPayment($payable)) {
            $result = $this->processor->processPaidSession($session, $paidAmount, $data, allowEndedSession: true);

            if ($result['success'] ?? false) {
                Log::warning('BTN VA Callback - Late payment settled', [
                    'session_id' => $session->id,
                    'previous_status' => $session->status,
                ]);

                return $success();
            }

            $reason = 'Settlement otomatis gagal: '.($result['error'] ?? 'unknown');
        } else {
            $payableStatus = $payable ? $gatewayService->payableStatus($payable) : null;
            $reason = sprintf(
                'Pembayaran diterima setelah Virtual Account %s; transaksi berstatus %s.',
                $session->status === PaymentGatewaySession::STATUS_FAILED ? 'gagal dibuat' : 'kedaluwarsa',
                $payableStatus ?? 'tidak ditemukan',
            );
        }

        $this->flagForReview($paymentRequestId, $session, $data, $reason);

        return $success();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function flagForReview(string $paymentRequestId, PaymentGatewaySession $session, array $data, string $reason, string $providerStatus = 'paid_after_expiry'): void
    {
        PaymentGatewayCallbackEvent::query()
            ->where('provider', 'btn')
            ->where('payment_request_id', $paymentRequestId)
            ->update([
                'review_status' => PaymentGatewayCallbackEvent::REVIEW_PENDING,
                'review_reason' => $reason,
                'updated_at' => now(),
            ]);

        $session->forceFill([
            'provider_status' => $providerStatus,
            'payment_request_id' => $paymentRequestId,
            'callback_payload' => $data,
        ])->save();

        Log::warning('BTN VA Callback - Late payment needs review', [
            'session_id' => $session->id,
            'reason' => $reason,
        ]);
    }

    /**
     * Status transaksi simpanan (utama atau sibling) yang sudah ditolak/dibatalkan, bila ada.
     */
    private function declinedSavingStatus(PaymentGatewaySession $session): ?string
    {
        $payable = $session->payable;

        if (! $payable instanceof SavingTransaction) {
            return null;
        }

        $siblingIds = (array) data_get($session->request_payload, 'sibling_payable_ids', []);

        return SavingTransaction::query()
            ->whereKey([$payable->getKey(), ...$siblingIds])
            ->whereIn('confirmation_status', ['rejected', 'cancelled'])
            ->value('confirmation_status');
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
        ?int $cooperativeId = null,
    ): bool {
        return PaymentGatewayCallbackEvent::query()->insertOrIgnore([
            'cooperative_id' => $cooperativeId,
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
