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
    /**
     * Metode pembayaran untuk transaksi anggota lewat API (marketplace, simpanan, pinjaman, tabungan).
     *
     * "Kredit anggota" hanya untuk kasir, jadi selalu ditolak di sini: tanpa ini pembeli yang tahu ID-nya
     * bisa checkout tanpa membayar dan tanpa tagihan piutang. Bila $transactionType diberikan, metode yang
     * dibatasi ke jenis transaksi lain juga ditolak (kosong = untuk semua jenis).
     */
    public static function resolvePaymentMethod(int $paymentMethodId, int $cooperativeId, ?string $transactionType = null): PaymentMethod
    {
        $paymentMethod = PaymentMethod::query()
            ->whereKey($paymentMethodId)
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->exceptInternalMethods()
            ->exceptDisabledGateway()
            ->first();

        if (! $paymentMethod) {
            throw new RuntimeException('Metode pembayaran tidak ditemukan atau tidak aktif.');
        }

        $allowed = $paymentMethod->allowed_transaction_types ?? [];

        if ($transactionType !== null && $allowed !== [] && ! in_array($transactionType, $allowed, true)) {
            throw new RuntimeException('Metode pembayaran ini tidak tersedia untuk jenis transaksi ini.');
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
