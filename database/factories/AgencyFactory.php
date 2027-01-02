<?php

namespace Database\Factories;

use App\Enums\CooperativeType;
use App\Models\Agency;
use App\Models\Cooperative;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Agency>
 */
class AgencyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cooperative_id' => fn (): int => Cooperative::query()->create([
                'name' => 'Koperasi '.fake()->unique()->company(),
                'type' => CooperativeType::Umum,
            ])->id,
            'name' => 'Dinas '.fake()->unique()->words(2, true),
            'code' => fake()->unique()->bothify('OPD-###??'),
            'treasurer_name' => fake()->name(),
            'treasurer_phone' => '0812'.fake()->numerify('########'),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
