<?php

namespace Database\Factories;

use App\Actions\PlaceOrder;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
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
            'code' => fake()->unique()->regexify('['.PlaceOrder::CODE_ALPHABET.']{6}'),
            'customer_name' => fake()->name(),
            'customer_whatsapp' => '628'.fake()->numerify('#########'),
            'customer_email' => fake()->safeEmail(),
            'shipping_address' => fake()->address(),
            'subtotal' => fake()->numberBetween(5, 50) * 10000,
            'dp_amount' => 0,
            'amount_paid' => 0,
            'payment_status' => PaymentStatus::Unpaid,
            'fulfillment_status' => FulfillmentStatus::Pending,
            'tracking_number' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'payment_status' => PaymentStatus::Paid,
        ])->afterMaking(function (Order $order) {
            $order->amount_paid = $order->subtotal;
        });
    }
}
