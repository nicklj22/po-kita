<?php

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\URL;

test('the signed tracking link shows the order', function () {
    $order = Order::factory()->create(['code' => 'K7Q3MX', 'subtotal' => 200000, 'dp_amount' => 100000]);
    OrderItem::factory()->for($order)->create(['item_name' => 'Hoodie (XL)', 'unit_price' => 100000, 'qty' => 2]);

    $this->get(URL::signedRoute('orders.track', $order))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex" />', false)
        ->assertSee('K7Q3MX')
        ->assertSee('Pay the Rp 100.000 down payment to confirm your order.')
        ->assertSee('Unpaid')
        ->assertSeeInOrder(['Hoodie (XL)', '2 × Rp 100.000', 'Rp 200.000'])
        ->assertSee($order->shipping_address);
});

test('a paid order has no next payment step', function () {
    $order = Order::factory()->paid()->create(['payment_status' => PaymentStatus::Paid]);

    $this->get(URL::signedRoute('orders.track', $order))
        ->assertOk()
        ->assertSee('Paid')
        ->assertDontSee('Send proof');
});

test('a cancelled order shows nothing still to pay', function () {
    $order = Order::factory()->create(['subtotal' => 185000, 'fulfillment_status' => FulfillmentStatus::Cancelled]);
    $refunded = Order::factory()->create(['subtotal' => 185000, 'amount_paid' => 50000, 'payment_status' => PaymentStatus::Refunded, 'fulfillment_status' => FulfillmentStatus::Cancelled]);

    $this->get(URL::signedRoute('orders.track', $order))
        ->assertSee('This order was cancelled.')
        ->assertDontSee('Still to pay');
    $this->get(URL::signedRoute('orders.track', $refunded))->assertDontSee(['Still to pay', 'Rp 135.000']);

    $order->forceFill(['fulfillment_status' => FulfillmentStatus::Pending])->save();

    $this->get(URL::signedRoute('orders.track', $order))->assertSeeInOrder(['Still to pay', 'Rp 185.000']);
});

test('the tracking page rejects an unsigned or edited link', function () {
    $order = Order::factory()->create(['code' => 'K7Q3MX']);
    $other = Order::factory()->create(['code' => 'P4W8ZN']);

    $this->get(route('orders.track', $order))->assertForbidden();

    $this->get(str_replace('K7Q3MX', 'P4W8ZN', URL::signedRoute('orders.track', $order)))->assertForbidden();

    $this->get(str_replace('K7Q3MX', 'ZZZZZZ', URL::signedRoute('orders.track', $order)))->assertForbidden();

    $this->get(URL::signedRoute('orders.track', $order).'&page=2')->assertForbidden();

    $this->get(URL::signedRoute('orders.track', $other))->assertOk();
});

test('the order page shows how far the order is, except for a cancelled order', function () {
    $order = Order::factory()->create(['fulfillment_status' => FulfillmentStatus::Ready]);

    $this->get(URL::signedRoute('orders.track', $order))->assertSeeInOrder(['Order progress', 'Pending', 'Processing', 'aria-current="step"', 'Ready', 'Shipped', 'Completed'], false);

    $order->forceFill(['fulfillment_status' => FulfillmentStatus::Cancelled])->save();

    $this->get(URL::signedRoute('orders.track', $order))->assertDontSee('Order progress');
});

test('an order paid twice shows the extra instead of a negative amount', function () {
    $order = Order::factory()->create(['subtotal' => 200000, 'amount_paid' => 400000, 'payment_status' => PaymentStatus::Paid]);

    $this->get(URL::signedRoute('orders.track', $order))
        ->assertOk()
        ->assertSeeInOrder(['Still to pay', 'Rp 0', 'Paid too much', 'Rp 200.000'])
        ->assertDontSee('Rp -');
});

test('a store without a QRIS image shows a sample that is clearly not payable', function () {
    $order = Order::factory()->create();
    PaymentMethod::factory()->for($order->batch->store)->create(['type' => PaymentMethodType::Bank]);

    $this->get(URL::signedRoute('orders.track', $order))
        ->assertSee(['QRIS (sample)', 'It cannot receive money'])
        ->assertSee('data:image/svg+xml;base64,', false)
        ->assertSee('Send proof');

    PaymentMethod::factory()->for($order->batch->store)->create(['type' => PaymentMethodType::Qris, 'qris_image_path' => 'qris/store.png']);

    $this->get(URL::signedRoute('orders.track', $order))
        ->assertSee('Pay by transfer or QRIS')
        ->assertSee('qris/store.png', false)
        ->assertDontSee('QRIS (sample)');
});

test('a store without any account shows no sample either', function () {
    $this->get(URL::signedRoute('orders.track', Order::factory()->create()))
        ->assertSee('The seller has not added a payment account yet.')
        ->assertDontSee('QRIS (sample)');
});
