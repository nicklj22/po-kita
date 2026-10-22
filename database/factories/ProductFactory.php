<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'batch_id' => Batch::factory(),
            'name' => ucfirst(fake()->word().' '.fake()->word()),
            'image_path' => null,
            'price' => fake()->numberBetween(10, 300) * 1000,
            'quota' => null,
        ];
    }
}
