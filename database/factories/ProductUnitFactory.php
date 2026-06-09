<?php

namespace Database\Factories;

use App\Models\Cooperative;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductUnit>
 */
class ProductUnitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'cooperative_id' => Cooperative::factory(),
            'label' => fake()->randomElement(['Pcs', 'Pack (6)', 'Dus (24)', 'Lusin (12)']),
            'unit' => fake()->randomElement(['pcs', 'pack', 'dus', 'lusin']),
            'conversion_factor' => 1,
            'selling_price' => fake()->randomFloat(2, 1000, 100000),
            'member_selling_price' => null,
            'is_default' => false,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    public function default(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_default' => true,
            'conversion_factor' => 1,
            'unit' => 'pcs',
            'label' => 'Pcs',
        ]);
    }

    public function pack(int $conversionFactor = 6): static
    {
        return $this->state(fn (array $attributes) => [
            'unit' => 'pack',
            'label' => "Pack ({$conversionFactor})",
            'conversion_factor' => $conversionFactor,
        ]);
    }

    public function dus(int $conversionFactor = 24): static
    {
        return $this->state(fn (array $attributes) => [
            'unit' => 'dus',
            'label' => "Dus ({$conversionFactor})",
            'conversion_factor' => $conversionFactor,
        ]);
    }
}
