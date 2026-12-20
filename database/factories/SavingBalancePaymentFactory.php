<?php

namespace Database\Factories;

use App\Models\SavingBalancePayment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Baris pembayaran saja: relasi (anggota, rekening, transaksi simpanan, belanja) wajib diberikan pemanggil
 * lewat state; pembayaran sungguhan dibuat oleh SavingBalancePaymentService.
 *
 * @extends Factory<SavingBalancePayment>
 */
class SavingBalancePaymentFactory extends Factory
{
    protected $model = SavingBalancePayment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'amount' => fake()->numberBetween(10, 500) * 1000,
            'refunded_at' => null,
        ];
    }

    public function refunded(): static
    {
        return $this->state(fn (): array => ['refunded_at' => now()]);
    }
}
