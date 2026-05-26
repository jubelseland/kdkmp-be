<?php

namespace Database\Factories;

use App\Models\SimkopdesNationalProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SimkopdesNationalProduct>
 */
class SimkopdesNationalProductFactory extends Factory
{
    protected $model = SimkopdesNationalProduct::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_code' => 'SKU'.strtoupper(fake()->unique()->bothify('??????')),
            'name' => fake()->words(3, true),
            'barcode' => fake()->optional()->ean13(),
            'synced_from_simkopdes_at' => now(),
        ];
    }
}
