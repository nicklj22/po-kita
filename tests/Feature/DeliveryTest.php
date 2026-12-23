<?php

use App\Actions\PlaceOrder;
use App\Enums\DeliveryMethod;
use App\Enums\DpType;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Notifications\OrderReady;
use App\Notifications\PaymentConfirmed;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Notification::fake();

    $this->batch = Batch::factory()->open()->create(['flat_shipping_fee' => 15000, 'allow_pickup' => true, 'pickup_location' => 'Stasiun Tebet, Sabtu 10.00']);
    $this->product = Product::factory()->for($this->batch)->create(['price' => 50000]);
    $this->seller = $this->batch->store->user;

    $this->checkout = fn (array $input = []) => $this->from(route('checkout.create', $this->batch))->post(route('checkout.store', $this->batch), [
        'items' => [['product_id' => $this->product->id, 'qty' => 2]],
        'customer_name' => 'Rani',
        'customer_whatsapp' => '081234567890',
        'delivery_method' => 'shipping',
        'shipping_address' => 'Jl. Mawar No. 5',
        ...$input,
    ]);

    // An order whose fee the seller sets later, with the given amount already paid.
    $this->feeLater = function (int $paid = 0, int $dp = 0): Order {
        $order = Order::factory()->for($this->batch)->create(['subtotal' => 100000, 'dp_amount' => $dp, 'shipping_fee' => null]);

        if ($paid > 0) {
            $order->recordPayment(Payment::factory()->for($order)->create(['amount' => $paid]));
        }

        return $order->refresh();
    };
});

test('a shipped order pays the flat fee on top of its items', function () {
    $this->withSession(["carts.{$this->batch->id}" => [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 2]]])
        ->get(route('checkout.create', $this->batch))
        ->assertOk()
        ->assertSee(['Shipping fee', 'Rp 15.000', 'Rp 115.000', 'Ship it to me', 'I pick it up', 'Stasiun Tebet, Sabtu 10.00'])
        ->assertSee('name="shown_total" value="115000"', false);

    ($this->checkout)(['shown_total' => 115000])->assertSessionHasNoErrors();

    expect(Order::sole())
        ->subtotal->toBe(100000)
        ->shipping_fee->toBe(15000)
        ->total()->toBe(115000)
        ->amountDue()->toBe(115000);
});

test('a picked-up order has no fee and no address', function () {
    ($this->checkout)(['delivery_method' => 'pickup', 'shown_total' => 100000])->assertSessionHasNoErrors();

    expect(Order::sole())
        ->delivery_method->toBe(DeliveryMethod::Pickup)
        ->shipping_fee->toBe(0)
        ->shipping_address->toBeNull()
        ->total()->toBe(100000);
});

test('the fee and the total come from the server, not from the form', function () {
    ($this->checkout)(['shipping_fee' => 1, 'shown_total' => 100001])
        ->assertSessionHasErrors(['order' => 'The seller changed a price. Your total is now Rp 115.000. Check your order, then place it again.']);

    ($this->checkout)(['shipping_fee' => 1])->assertSessionHasNoErrors();
    expect(Order::sole()->shipping_fee)->toBe(15000);
});

test('shipping needs an address, and only the ways the batch offers are accepted', function () {
    ($this->checkout)(['shipping_address' => ''])->assertSessionHasErrors('shipping_address');

    $this->batch->update(['allow_pickup' => false]);
    ($this->checkout)(['delivery_method' => 'pickup'])->assertSessionHasErrors('delivery_method');

    // Turned off between the form check and the locked check inside the transaction.
    expect(fn () => app(PlaceOrder::class)($this->batch, [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 1]], [
        'customer_name' => 'Rani', 'customer_whatsapp' => '6281234567890', 'delivery_method' => 'pickup',
    ]))->toThrow(ValidationException::class, 'The seller changed how orders are delivered.')
        ->and(Order::count())->toBe(0);
});

test('the down payment is a share of the items, not of the shipping', function () {
    $this->batch->update(['dp_type' => DpType::Percent, 'dp_value' => 50]);

    ($this->checkout)()->assertSessionHasNoErrors();

    expect(Order::sole()->dp_amount)->toBe(50000);
});

test('without a flat fee the buyer sees that it comes later', function () {
    $this->batch->update(['flat_shipping_fee' => null, 'allow_pickup' => false]);

    $this->withSession(["carts.{$this->batch->id}" => [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 2]]])
        ->get(route('checkout.create', $this->batch))
        ->assertSee(['Added by the seller later', 'Total without shipping', 'You pay the shipping fee when your order is ready.'])
        ->assertDontSee('I pick it up');

    ($this->checkout)(['shown_total' => 100000])->assertSessionHasNoErrors();
    $order = Order::sole();

    expect($order->awaitsShippingFee())->toBeTrue();
    $this->get(URL::signedRoute('orders.track', $order))->assertSee(['Added by the seller later', 'Total without shipping']);
});

test('an order gets its fee before it can be ready', function () {
    $order = ($this->feeLater)(100000);
    $order->updateFulfillmentStatus(FulfillmentStatus::Processing);

    expect($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and(fn () => $order->updateFulfillmentStatus(FulfillmentStatus::Ready))->toThrow(ValidationException::class, 'Set the shipping fee before');

    $this->actingAs($this->seller)->get(route('orders.show', $order))->assertSee('Set the shipping fee first.')->assertDontSee('Mark ready');
    $this->patch(route('orders.shipping-fee', $order), ['shipping_fee' => 12000])->assertSessionHasNoErrors();

    expect($order->refresh()->payment_status)->toBe(PaymentStatus::DpPaid)
        ->and($order->paymentLabel())->toBe('Partly paid')
        ->and($order->amountDue())->toBe(12000);
    Notification::assertNotSentTo($order, OrderReady::class);

    $order->updateFulfillmentStatus(FulfillmentStatus::Ready);
    Notification::assertSentTo($order, OrderReady::class, fn (OrderReady $mail) => str_contains((string) $mail->toMail($order)->render(), 'Rp 12.000'));
    $this->get(URL::signedRoute('orders.track', $order))->assertSee(['Partly paid', 'Pay the remaining Rp 12.000.']);

    $order->recordPayment(Payment::factory()->for($order)->create(['amount' => 12000]));
    expect($order->payment_status)->toBe(PaymentStatus::Paid);
});

test('changing the fee of a ready order tells the buyer the new amount', function () {
    $order = Order::factory()->for($this->batch)->paid()->create(['subtotal' => 100000, 'shipping_fee' => 10000, 'fulfillment_status' => FulfillmentStatus::Ready]);
    $save = fn (int $fee) => $this->actingAs($this->seller)->patch(route('orders.shipping-fee', $order), ['shipping_fee' => $fee]);

    $save(10000)->assertSessionHasNoErrors();
    Notification::assertNothingSentTo($order);

    $save(18000);
    expect($order->refresh()->payment_status)->toBe(PaymentStatus::DpPaid);
    Notification::assertSentToTimes($order, OrderReady::class, 1);

    $save(18000);
    Notification::assertSentToTimes($order, OrderReady::class, 1);

    // Back to what the buyer already paid: nothing is due, so there is nothing to tell.
    $save(10000);
    expect($order->refresh()->payment_status)->toBe(PaymentStatus::Paid);
    Notification::assertSentToTimes($order, OrderReady::class, 1);
});

test('changing the fee of a ready order asks for nothing while the buyer\'s proof waits', function () {
    Notification::fake();
    $order = Order::factory()->for($this->batch)->create(['subtotal' => 200000, 'dp_amount' => 50000, 'amount_paid' => 50000, 'payment_status' => PaymentStatus::DpPaid, 'fulfillment_status' => FulfillmentStatus::Ready]);
    $payment = $order->startPayment('proofs/siti.jpg');

    $order->setShippingFee(20000);
    Notification::assertNothingSent();

    // Once the seller approves the proof, the buyer is asked for the difference only.
    $payment->approve($this->batch->store->user);
    $mail = Notification::sent($order, PaymentConfirmed::class)->sole()->toMail($order->fresh());
    expect($mail->actionText)->toBe('Pay Rp 20.000');
});

test('the fee is fixed once the order has left, was cancelled, or is picked up', function (array $state) {
    $order = Order::factory()->for($this->batch)->paid()->create(['shipping_fee' => 10000, ...$state]);

    $this->actingAs($this->seller)->patch(route('orders.shipping-fee', $order), ['shipping_fee' => 20000])->assertSessionHasErrors('shipping_fee');
    $this->get(route('orders.show', $order))->assertDontSee(route('orders.shipping-fee', $order));

    expect($order->refresh()->shipping_fee)->toBe(10000);
})->with([
    'shipped' => [['fulfillment_status' => FulfillmentStatus::Shipped]],
    'cancelled' => [['fulfillment_status' => FulfillmentStatus::Cancelled]],
    'refunded' => [['payment_status' => PaymentStatus::Refunded]],
    'pickup' => [['delivery_method' => DeliveryMethod::Pickup]],
]);

test('the fee must be a sensible amount, and only the seller sets it', function () {
    $order = ($this->feeLater)();

    $this->actingAs($this->seller);
    foreach (['', -1, 'abc', 10000001] as $fee) {
        $this->patch(route('orders.shipping-fee', $order), ['shipping_fee' => $fee])->assertSessionHasErrors('shipping_fee');
    }

    $this->actingAs(Batch::factory()->create()->store->user)->patch(route('orders.shipping-fee', $order), ['shipping_fee' => 1000])->assertForbidden();
});

test('a pickup order is picked up, a shipped order ships', function () {
    $pickup = Order::factory()->for($this->batch)->paid()->create(['delivery_method' => DeliveryMethod::Pickup, 'shipping_address' => null, 'fulfillment_status' => FulfillmentStatus::Ready]);
    $shipping = Order::factory()->for($this->batch)->paid()->create(['fulfillment_status' => FulfillmentStatus::Ready]);

    expect(fn () => $pickup->updateFulfillmentStatus(FulfillmentStatus::Shipped))->toThrow(ValidationException::class, 'cannot be shipped')
        ->and(fn () => $shipping->updateFulfillmentStatus(FulfillmentStatus::PickedUp))->toThrow(ValidationException::class, 'cannot be picked up');

    $this->get(URL::signedRoute('orders.track', $pickup))
        ->assertSee(['Your order is ready. Pick it up: Stasiun Tebet, Sabtu 10.00.', 'Picked up'])
        ->assertDontSee(['Shipping address', 'Shipped']);

    $this->actingAs($this->seller)->get(route('orders.show', $pickup))->assertSee('Mark picked up')->assertDontSee(['Mark shipped', 'Tracking number']);
    $this->patch(route('orders.status', $pickup), ['status' => 'picked_up'])->assertSessionHasNoErrors();
    $this->patch(route('orders.status', $pickup), ['status' => 'completed'])->assertSessionHasNoErrors();
    $this->patch(route('orders.tracking-number', $pickup), ['tracking_number' => 'JNE1'])->assertSessionHasErrors('tracking_number');

    expect($pickup->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Completed);
});

test('an unpaid order cannot be picked up', function () {
    $order = Order::factory()->for($this->batch)->create(['delivery_method' => DeliveryMethod::Pickup, 'fulfillment_status' => FulfillmentStatus::Ready]);

    expect(fn () => $order->updateFulfillmentStatus(FulfillmentStatus::PickedUp))->toThrow(ValidationException::class, 'must be fully paid');
});

test('the emails say how the order reaches the buyer and what is left to pay', function () {
    $body = fn (object $mail, Order $order): string => (string) $mail->toMail($order)->render();
    $pickup = Order::factory()->for($this->batch)->paid()->create(['delivery_method' => DeliveryMethod::Pickup, 'fulfillment_status' => FulfillmentStatus::Ready]);
    expect($body(new OrderReady, $pickup))->toContain('Pick it up: Stasiun Tebet, Sabtu 10.00.')->not->toContain('ready to ship');

    $unpaidPickup = Order::factory()->for($this->batch)->create(['delivery_method' => DeliveryMethod::Pickup, 'fulfillment_status' => FulfillmentStatus::Ready]);
    expect($body(new OrderReady, $unpaidPickup))->toContain('You can pick your order up once it is paid.')->not->toContain('ships');

    $confirmed = fn (Order $order) => new PaymentConfirmed($order->payments()->firstOrFail(), $order);
    $paidItems = ($this->feeLater)(100000);
    expect($body($confirmed($paidItems), $paidItems))->toContain('Only the shipping fee is left.')->not->toContain('fully paid');

    $dpPaid = ($this->feeLater)(40000, dp: 40000);
    expect($body($confirmed($dpPaid), $dpPaid))->toContain('Rp 60.000 plus the shipping fee');
});

test('the payments page sends the seller to the fee before asking for the rest', function () {
    $later = ($this->feeLater)(40000, dp: 40000);
    $this->actingAs($this->seller)->get(route('payments.index'))
        ->assertSee(['Rp 40.000 paid, Rp 60.000 plus shipping left', 'Set the shipping fee'])
        ->assertDontSee('Ask for the rest');

    $this->patch(route('orders.final-payment', $later))->assertSessionHasErrors('fulfillment_status');
});

test('an order paid in full with its shipping is not listed as paid too much', function () {
    $order = Order::factory()->for($this->batch)->paid()->create(['code' => 'FULL23', 'subtotal' => 100000, 'shipping_fee' => 15000]);

    $this->actingAs($this->seller)->get(route('payments.index'))->assertDontSee('FULL23');

    $order->setShippingFee(5000);
    $this->get(route('payments.index'))->assertSee(['FULL23', 'Rp 115.000 paid, Rp 10.000 more than the total']);
});

test('the seller chooses how a batch is delivered', function () {
    $form = fn (array $input) => $this->actingAs($this->seller)->put(route('batches.update', $this->batch), [
        'title' => 'PO Baru', 'slug' => 'po-baru', 'opens_at' => '2026-12-24T10:00', 'closes_at' => '2026-12-31T10:00', 'dp_type' => 'none', ...$input,
    ]);

    $form(['allow_shipping' => '0', 'allow_pickup' => '0'])->assertSessionHasErrors(['allow_shipping' => 'Choose shipping, pickup, or both.']);
    $form(['allow_shipping' => '1', 'allow_pickup' => '1', 'pickup_location' => ''])->assertSessionHasErrors('pickup_location');
    $form(['allow_shipping' => '1', 'allow_pickup' => '0', 'flat_shipping_fee' => ''])->assertSessionHasNoErrors();
    expect($this->batch->refresh())->flat_shipping_fee->toBeNull()->allow_pickup->toBeFalse();

    $form(['allow_shipping' => '0', 'allow_pickup' => '1', 'pickup_location' => 'Kantin FE'])->assertSessionHasNoErrors();
    expect($this->batch->refresh()->deliveryMethods())->toBe([DeliveryMethod::Pickup]);
    $this->get(route('batches.show', $this->batch))->assertSee('Pickup: Kantin FE.');
});

test('the batch page tells buyers how orders reach them', function (array $batch, string $text) {
    $this->batch->update($batch);

    $this->get(route('batches.public', $this->batch))->assertSee($text);
})->with([
    'flat fee' => [[], 'Shipped to you for Rp 15.000 per order. Pick it up: Stasiun Tebet, Sabtu 10.00.'],
    'free' => [['flat_shipping_fee' => 0], 'Shipped to you for free.'],
    'fee later' => [['flat_shipping_fee' => null, 'allow_pickup' => false], 'Shipped to you. The seller adds the shipping fee when your order is ready.'],
]);

test('the order list and export show the total with shipping', function () {
    Order::factory()->for($this->batch)->paid()->create(['subtotal' => 100000, 'shipping_fee' => 15000]);
    ($this->feeLater)();

    $this->actingAs($this->seller)->get(route('batches.orders.index', $this->batch))->assertSee(['Rp 115.000', 'Shipping fee not set']);

    $rows = exportedRows($this->get(route('batches.export', [$this->batch, 'orders', 'xlsx'])));
    expect($rows[0])->toMatchArray(['Delivery' => 'Shipping', 'Subtotal (Rp)' => 100000, 'Shipping (Rp)' => 15000, 'Total (Rp)' => 115000, 'Due (Rp)' => 0]);
    $this->get(route('batches.export', [$this->batch, 'orders', 'pdf']))->assertOk();
});
