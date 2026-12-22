<?php

namespace Database\Factories;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentType;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'type' => PaymentType::Full,
            'amount' => fake()->numberBetween(5, 50) * 10000,
            'status' => PaymentAttemptStatus::Pending,
            'proof_path' => null,
            'rejection_reason' => null,
            'verified_by' => null,
            'paid_at' => null,
        ];
    }
}
