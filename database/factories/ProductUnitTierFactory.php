<?php

namespace Database\Factories;

use App\Models\ProductUnit;
use App\Models\ProductUnitTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductUnitTier>
 */
class ProductUnitTierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_unit_id' => ProductUnit::factory(),
            'min_quantity' => fake()->randomElement([2, 5, 10]),
            'price' => fake()->randomFloat(2, 1000, 90000),
            'member_price' => null,
        ];
    }
}
