<?php

namespace App\Support;

use App\Models\Member;
use App\Models\PaymentGatewaySession;
use App\Models\PaymentMethod;
use App\Services\PaymentGateway\PaymentGatewayService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RuntimeException;

final class PaymentGatewayApiHelper
{
    public static function resolvePaymentMethod(Request $request, int $cooperativeId): PaymentMethod
    {
        $paymentMethod = PaymentMethod::query()
            ->whereKey($request->integer('payment_method_id'))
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
        Member $member,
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
     * @return array<string, mixed>|null
     */
    public static function paymentPayload(?PaymentGatewaySession $session): ?array
    {
        if (! $session) {
            return null;
        }

        return app(PaymentGatewayService::class)->toPaymentPayload($session);
    }
}
