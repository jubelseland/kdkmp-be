<?php

namespace Database\Factories;

use App\Models\PaymentGatewaySession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentGatewaySession>
 */
class PaymentGatewaySessionFactory extends Factory
{
    protected $model = PaymentGatewaySession::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => 'btn',
            'channel' => 'virtual_account',
            'va_strategy' => 'primary',
            'amount' => 10000,
            'currency' => 'IDR',
            'status' => PaymentGatewaySession::STATUS_PENDING,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentGatewaySession::STATUS_PENDING,
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentGatewaySession::STATUS_PAID,
            'paid_at' => now(),
            'idempotency_key' => null,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentGatewaySession::STATUS_EXPIRED,
            'idempotency_key' => null,
            'expired_at' => now()->subMinute(),
        ]);
    }
}
