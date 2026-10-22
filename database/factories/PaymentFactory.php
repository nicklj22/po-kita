<?php

namespace Database\Factories;

use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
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
            'method' => PaymentChannel::Manual,
            'amount' => fake()->numberBetween(5, 50) * 10000,
            'status' => PaymentAttemptStatus::Pending,
            'gateway_order_id' => null,
            'proof_path' => null,
            'rejection_reason' => null,
            'gateway_payload' => null,
            'verified_by' => null,
            'paid_at' => null,
        ];
    }

    public function midtrans(): static
    {
        return $this->state(fn (array $attributes) => [
            'method' => PaymentChannel::Midtrans,
            'gateway_order_id' => 'POK-'.fake()->unique()->regexify('[A-Z0-9]{6}').'-FULL-1',
        ]);
    }
}
