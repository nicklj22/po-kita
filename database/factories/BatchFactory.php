<?php

namespace Database\Factories;

use App\Enums\BatchStatus;
use App\Enums\DpType;
use App\Models\Batch;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Batch>
 */
class BatchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'title' => 'PO '.ucfirst(fake()->word()).' '.fake()->word(),
            'slug' => fake()->unique()->slug(3),
            'status' => BatchStatus::Draft,
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addWeek(),
            'dp_type' => DpType::None,
            'dp_value' => 0,
        ];
    }

    public function open(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BatchStatus::Open,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BatchStatus::Closed,
            'opens_at' => now()->subWeeks(2),
            'closes_at' => now()->subDay(),
        ]);
    }
}
