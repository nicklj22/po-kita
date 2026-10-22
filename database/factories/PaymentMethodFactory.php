<?php

namespace Database\Factories;

use App\Enums\PaymentMethodType;
use App\Models\PaymentMethod;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentMethod>
 */
class PaymentMethodFactory extends Factory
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
            'type' => PaymentMethodType::Bank,
            'provider' => fake()->randomElement(['BCA', 'BNI', 'BRI', 'Mandiri']),
            'account_name' => fake()->name(),
            'account_number' => fake()->numerify('##########'),
            'qris_image_path' => null,
        ];
    }

    public function ewallet(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => PaymentMethodType::Ewallet,
            'provider' => fake()->randomElement(['GoPay', 'OVO', 'DANA', 'ShopeePay']),
            'account_number' => '08'.fake()->numerify('##########'),
        ]);
    }

    public function qris(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => PaymentMethodType::Qris,
            'provider' => 'QRIS',
            'account_number' => null,
            'qris_image_path' => 'qris/'.fake()->uuid().'.png',
        ]);
    }
}
