<?php

namespace Database\Factories;

use App\Models\Cooperative;
use App\Models\PosShift;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PosShift>
 */
class PosShiftFactory extends Factory
{
    protected $model = PosShift::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cooperative_id' => Cooperative::query()->value('id') ?? 1,
            'store_id' => Store::query()->value('id') ?? 1,
            'cashier_id' => User::factory(),
            'status' => PosShift::STATUS_OPEN,
            'open_lock' => true,
            'opened_at' => now(),
            'opening_cash' => fake()->randomElement([0, 100000, 200000, 500000]),
        ];
    }

    public function closed(float $countedCash = 0): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PosShift::STATUS_CLOSED,
            'open_lock' => null,
            'closed_at' => now(),
            'expected_cash' => $attributes['opening_cash'] ?? 0,
            'counted_cash' => $countedCash,
            'cash_difference' => $countedCash - (float) ($attributes['opening_cash'] ?? 0),
            'closing_summary' => [],
        ]);
    }
}
