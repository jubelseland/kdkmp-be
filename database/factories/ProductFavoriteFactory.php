<?php

namespace Database\Factories;

use App\Models\ProductFavorite;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductFavorite>
 */
class ProductFavoriteFactory extends Factory
{
    /**
     * Product belum punya factory, jadi `product_id` wajib diberikan saat membuat data.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
        ];
    }
}
