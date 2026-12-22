<?php

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;

beforeEach(function () {
    $this->store = Store::factory()->create(['name' => 'Jastip Demo']);
    $this->actingAs($this->store->user);
});

function receivedPayment(Order $order, int $amount, string $paidAt): Payment
{
    return Payment::factory()->for($order)->create([
        'amount' => $amount,
        'status' => PaymentAttemptStatus::Paid,
        'paid_at' => $paidAt,
    ]);
}

test('a new store sees empty states instead of numbers it does not have', function () {
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee(['Jastip Demo', 'Nothing waiting', 'No active batches', 'No payments received in the last 30 days.'])
        ->assertDontSee('data-revenue-chart', false);
});

test('the summary counts only this store\'s active batches, orders, and revenue', function () {
    $open = Batch::factory()->for($this->store)->open()->create();
    $fulfilling = Batch::factory()->for($this->store)->create(['status' => BatchStatus::Fulfilling]);
    Batch::factory()->for($this->store)->create(['status' => BatchStatus::Draft]);
    Batch::factory()->for($this->store)->create(['status' => BatchStatus::Completed]);

    Order::factory()->for($open)->count(2)->create();
    $dpPaid = Order::factory()->for($open)->create(['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000]);
    $paid = Order::factory()->for($fulfilling)->paid()->create();
    Order::factory()->for($open)->create(['fulfillment_status' => FulfillmentStatus::Cancelled]);
    $refunded = Order::factory()->for($fulfilling)->create([
        'amount_paid' => 80000,
        'payment_status' => PaymentStatus::Refunded,
        'fulfillment_status' => FulfillmentStatus::Cancelled,
    ]);

    receivedPayment($dpPaid, 50000, now()->subDays(3));
    receivedPayment($paid, 120000, now()->subDays(40));
    receivedPayment($refunded, 80000, now()->subDays(2));
    Payment::factory()->for($paid)->create(['amount' => 999000]);

    $otherStoresOrder = Order::factory()->for(Batch::factory()->open())->paid()->create();
    receivedPayment($otherStoresOrder, 777000, now()->subDay());

    $response = $this->get(route('dashboard'))->assertOk();

    expect($response->viewData('activeBatches')->modelKeys())->toEqualCanonicalizing([$open->id, $fulfilling->id])
        ->and($response->viewData('orderCount'))->toBe(4)
        ->and($response->viewData('unpaidCount'))->toBe(2)
        ->and($response->viewData('revenue'))->toBe(170000);

    $response->assertSeeInOrder(['Revenue', 'Rp 170.000', 'Active batches', '2', 'Orders', '4', 'Unpaid orders', '2'])
        ->assertSee(e(route('batches.orders.index', ['batch' => $open, 'payment' => 'unpaid'])), false)
        ->assertSee('2 unpaid');
});

test('revenue per day groups payments by WIB date over the last 30 days', function () {
    $this->travelTo('2026-10-24 09:00');
    $order = Order::factory()->for(Batch::factory()->for($this->store)->open())->paid()->create();

    receivedPayment($order, 200000, '2026-10-23 23:30');
    receivedPayment($order, 50000, '2026-10-24 00:30');
    receivedPayment($order, 25000, '2026-10-24 08:00');
    receivedPayment($order, 10000, '2026-09-25 00:00');
    receivedPayment($order, 999000, '2026-09-24 23:59');

    $response = $this->get(route('dashboard'));
    $days = $response->viewData('revenueDays');

    expect($days)->toHaveCount(30)
        ->and($days->first())->toMatchArray(['date' => '2026-09-25', 'amount' => 10000])
        ->and($days->get(28))->toMatchArray(['date' => '2026-10-23', 'amount' => 200000])
        ->and($days->last())->toMatchArray(['date' => '2026-10-24', 'label' => '24 Oct', 'amount' => 75000])
        ->and($days->sum('amount'))->toBe(285000);

    $response->assertSee('Rp 285.000 received from 25 Sep to 24 Oct.')
        ->assertSee('data-revenue-chart', false)
        ->assertSeeInOrder(['Show the daily amounts', 'Sat 24 Oct 2026', 'Rp 75.000', 'Fri 23 Oct 2026', 'Rp 200.000']);
});

test('alerts show proofs to check and orders from the last 24 hours', function () {
    $batch = Batch::factory()->for($this->store)->open()->create(['title' => 'PO Snack Jepang']);
    $recent = Order::factory()->for($batch)->create(['code' => 'NEW234', 'customer_name' => 'Ayu Lestari', 'created_at' => now()->subHours(2)]);
    Order::factory()->for($batch)->create(['code' => 'OLD234', 'created_at' => now()->subDays(2)]);
    Order::factory()->create(['code' => 'OTHER2', 'created_at' => now()->subHour()]);

    Payment::factory()->for($recent)->create();
    Payment::factory()->for($recent)->create(['status' => PaymentAttemptStatus::Rejected]);
    Payment::factory()->create();

    $this->get(route('dashboard'))
        ->assertSee(['1 transfer proof to check', 'Check proofs', '1 new order in the last 24 hours', 'NEW234', 'Ayu Lestari', 'PO Snack Jepang'])
        ->assertSee(e(route('orders.show', $recent)), false)
        ->assertDontSee(['OLD234', 'OTHER2', 'Nothing waiting']);
});

test('the new order alert lists five and counts the rest', function () {
    Order::factory()->for(Batch::factory()->for($this->store)->open())->count(7)->create();

    $response = $this->get(route('dashboard'))
        ->assertSee(['7 new orders in the last 24 hours', 'And 2 more. Open a batch to see all its orders.']);

    expect($response->viewData('newOrders'))->toHaveCount(5);
});

test('the revenue chart can switch to the last 7 days', function () {
    $this->travelTo('2026-10-24 09:00');
    $order = Order::factory()->for(Batch::factory()->for($this->store)->open())->paid()->create();

    receivedPayment($order, 200000, '2026-10-18 00:00');
    receivedPayment($order, 50000, '2026-10-17 23:59');

    $this->get(route('dashboard'))
        ->assertSee(['7 days', '30 days', 'Revenue per day, last 7 days'])
        ->assertSee('name="revenue-range"', false)
        ->assertSee('Rp 200.000 received from 18 Oct to 24 Oct.')
        ->assertSee('Rp 250.000 received from 25 Sep to 24 Oct.');
});
