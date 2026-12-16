<?php

namespace App\Support;

use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\PaymentGateway\PaymentGatewayService;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

final class PaymentGatewayApiHelper
{
    public static function resolvePaymentMethod(int $paymentMethodId, int $cooperativeId): PaymentMethod
    {
        $paymentMethod = PaymentMethod::query()
            ->whereKey($paymentMethodId)
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->first();

        if (! $paymentMethod) {
            throw new RuntimeException('Metode pembayaran tidak ditemukan atau tidak aktif.');
        }

        return $paymentMethod;
    }

    public static function initiateIfAutomatic(
        PaymentMethod $paymentMethod,
        Model $payable,
        Member|User $member,
        float $amount,
        ?string $description = null,
    ): ?PaymentGatewaySession {
        if (! $paymentMethod->isAutomatic()) {
            return null;
        }

        return app(PaymentGatewayService::class)->initiate(
            paymentMethod: $paymentMethod,
            payable: $payable,
            member: $member,
            amount: $amount,
            description: $description,
        );
    }

    /**
     * @return array{
     *     mode: string,
     *     provider: string,
     *     channel: string,
     *     session_id: int,
     *     virtual_account_no: string|null,
     *     amount: float,
     *     expired_at: string|null,
     *     status: string,
     *     va_strategy: string|null,
     *     is_primary_va: bool
     * }|null
     */
    public static function paymentPayload(?PaymentGatewaySession $session): ?array
    {
        if (! $session) {
            return null;
        }

        return app(PaymentGatewayService::class)->toPaymentPayload($session);
    }
}
