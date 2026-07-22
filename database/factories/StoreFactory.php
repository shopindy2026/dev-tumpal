<?php

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    public function definition(): array
    {
        $handle = fake()->unique()->slug(2);

        return [
            'name' => fake()->company(),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
            'contact_email' => null,
            'contact_phone' => null,
            'timezone' => 'Asia/Jakarta',
            'logo_path' => null,
            'hero_product_id' => null,
        ];
    }
}
