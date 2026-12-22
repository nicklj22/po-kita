<?php

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->batch = Batch::factory()->open()->create();
    $this->actingAs($this->batch->store->user);
});

function bulkMove(Batch $batch, array $orders, FulfillmentStatus $status)
{
    return test()->from(route('batches.orders.index', $batch))->patch(route('batches.orders.status', $batch), [
        'orders' => collect($orders)->map(fn (Order $order) => $order->id)->all(),
        'status' => $status->value,
    ]);
}

test('the orders page lists the batch orders, newest first, with their items', function () {
    $older = Order::factory()->for($this->batch)->create(['code' => 'OLD234', 'customer_name' => 'Ayu Lestari']);
    OrderItem::factory()->for($older)->create(['item_name' => 'Tokyo Banana', 'qty' => 2]);
    Order::factory()->for($this->batch)->paid()->create(['code' => 'NEW234', 'customer_name' => 'Budi Santoso']);
    Order::factory()->create(['code' => 'OTHER2']);

    $this->get(route('batches.orders.index', $this->batch))
        ->assertOk()
        ->assertSeeInOrder(['NEW234', 'Budi Santoso', 'Paid', 'OLD234', 'Ayu Lestari', 'Tokyo Banana ×2', 'Unpaid'])
        ->assertDontSee('OTHER2');
});

test('a batch with no orders says so', function () {
    $this->get(route('batches.orders.index', $this->batch))
        ->assertOk()
        ->assertSee('No orders yet')
        ->assertDontSee('Select all on this page');
});

test('orders filter by payment and fulfilment status', function () {
    Order::factory()->for($this->batch)->create(['code' => 'UNPAID']);
    Order::factory()->for($this->batch)->paid()->create(['code' => 'PAIDPN']);
    Order::factory()->for($this->batch)->paid()->create(['code' => 'PAIDRD', 'fulfillment_status' => FulfillmentStatus::Ready]);

    $this->get(route('batches.orders.index', ['batch' => $this->batch, 'payment' => 'paid']))
        ->assertSee(['PAIDPN', 'PAIDRD'])
        ->assertDontSee('UNPAID');

    $this->get(route('batches.orders.index', ['batch' => $this->batch, 'payment' => 'paid', 'fulfillment' => 'ready']))
        ->assertSee('PAIDRD')
        ->assertDontSee(['PAIDPN', 'UNPAID']);

    $this->get(route('batches.orders.index', ['batch' => $this->batch, 'payment' => 'nonsense']))
        ->assertOk()
        ->assertSee(['UNPAID', 'PAIDPN', 'PAIDRD']);
});

test('orders search by code, name, or WhatsApp number as buyers type it', function () {
    Order::factory()->for($this->batch)->create(['code' => 'K7Q3MX', 'customer_name' => 'Citra Dewi', 'customer_whatsapp' => '6281111111111']);
    Order::factory()->for($this->batch)->create(['code' => 'P9R2ZT', 'customer_name' => 'Dimas Pratama', 'customer_whatsapp' => '6281234567890']);

    $search = fn (string $term) => $this->get(route('batches.orders.index', ['batch' => $this->batch, 'search' => $term]));

    $search('k7q')->assertSee('K7Q3MX')->assertDontSee('P9R2ZT');
    $search('dimas')->assertSee('P9R2ZT')->assertDontSee('K7Q3MX');
    $search('0812-3456')->assertSee('P9R2ZT')->assertDontSee('K7Q3MX');
    $search('+62 812 345')->assertSee('P9R2ZT')->assertDontSee('K7Q3MX');
    $search('nobody')->assertSee('No orders match these filters');
});

test('filters sent as arrays are ignored on the orders page and in the export', function () {
    Order::factory()->for($this->batch)->create(['code' => 'K7Q3MX']);
    $filters = ['search' => ['x'], 'payment' => ['paid'], 'fulfillment' => ['shipped']];

    $this->get(route('batches.orders.index', ['batch' => $this->batch, ...$filters]))
        ->assertOk()
        ->assertSee('K7Q3MX');

    $this->get(route('batches.export', ['batch' => $this->batch, 'report' => 'orders', 'format' => 'xlsx', ...$filters]))
        ->assertOk();
});

test('pages keep the filters', function () {
    Order::factory()->for($this->batch)->count(27)->create();
    Order::factory()->for($this->batch)->paid()->create();

    $this->get(route('batches.orders.index', ['batch' => $this->batch, 'payment' => 'unpaid']))
        ->assertSee('27 orders match these filters')
        ->assertSee('Page 1 of 2')
        ->assertSee(e(route('batches.orders.index', ['batch' => $this->batch, 'payment' => 'unpaid', 'page' => 2])), false);
});

test('another seller cannot open the orders, an order, or the recap', function () {
    $order = Order::factory()->for($this->batch)->create();
    $this->actingAs(Store::factory()->create()->user);

    $this->get(route('batches.orders.index', $this->batch))->assertForbidden();
    $this->get(route('batches.recap', $this->batch))->assertForbidden();
    $this->get(route('orders.show', $order))->assertForbidden();
    $this->patch(route('orders.status', $order), ['status' => 'processing'])->assertForbidden();
    $this->patch(route('orders.tracking-number', $order), ['tracking_number' => 'X'])->assertForbidden();
    $this->patch(route('orders.refund', $order))->assertForbidden();
    bulkMove($this->batch, [$order], FulfillmentStatus::Processing)->assertForbidden();

    expect($order->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Pending);
});

test('a bulk update moves the orders that can move and lists the rest', function () {
    $pending = Order::factory()->for($this->batch)->create();
    $alsoPending = Order::factory()->for($this->batch)->create();
    $ready = Order::factory()->for($this->batch)->create(['code' => 'READY2', 'fulfillment_status' => FulfillmentStatus::Ready]);

    bulkMove($this->batch, [$pending, $alsoPending, $ready], FulfillmentStatus::Processing)
        ->assertRedirect(route('batches.orders.index', $this->batch))
        ->assertSessionHas('status', '2 orders moved to Processing.')
        ->assertSessionHas('skipped', [['code' => 'READY2', 'reason' => 'An order that is ready cannot move to processing.']]);

    expect($pending->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Processing)
        ->and($alsoPending->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Processing)
        ->and($ready->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Ready);
});

test('bulk shipping skips orders that are not fully paid', function () {
    $paid = Order::factory()->for($this->batch)->paid()->create(['fulfillment_status' => FulfillmentStatus::Ready]);
    $dpPaid = Order::factory()->for($this->batch)->create([
        'code' => 'DPPAID',
        'payment_status' => PaymentStatus::DpPaid,
        'fulfillment_status' => FulfillmentStatus::Ready,
    ]);

    bulkMove($this->batch, [$paid, $dpPaid], FulfillmentStatus::Shipped)
        ->assertSessionHas('status', '1 order moved to Shipped.')
        ->assertSessionHas('skipped', [['code' => 'DPPAID', 'reason' => 'An order must be fully paid before it ships.']]);

    expect($paid->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Shipped)
        ->and($dpPaid->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Ready);

    $this->get(route('batches.orders.index', $this->batch))
        ->assertSee(['1 order was not moved', 'DPPAID', 'An order must be fully paid before it ships.']);
});

test('bulk ready asks down-payment buyers for the rest', function () {
    $order = Order::factory()->for($this->batch)->create([
        'subtotal' => 200000,
        'dp_amount' => 100000,
        'amount_paid' => 100000,
        'payment_status' => PaymentStatus::DpPaid,
        'fulfillment_status' => FulfillmentStatus::Processing,
    ]);

    bulkMove($this->batch, [$order], FulfillmentStatus::Ready);

    expect($order->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Ready)
        ->and($order->duePayment()?->value)->toBe('final');
});

test('bulk updates only touch orders in the seller\'s own batch', function () {
    $own = Order::factory()->for($this->batch)->create();
    $otherSellers = Order::factory()->create();
    $ownOtherBatch = Order::factory()->for(Batch::factory()->for($this->batch->store))->create();

    bulkMove($this->batch, [$own, $otherSellers], FulfillmentStatus::Processing)
        ->assertSessionHasErrors(['orders.1' => 'Some of the selected orders are not in this batch.']);

    bulkMove($this->batch, [$ownOtherBatch], FulfillmentStatus::Processing)
        ->assertSessionHasErrors('orders.0');

    expect($own->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Pending)
        ->and($otherSellers->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Pending)
        ->and($ownOtherBatch->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Pending);
});

test('bulk updates need a selection and cannot cancel orders', function () {
    $order = Order::factory()->for($this->batch)->create();

    bulkMove($this->batch, [], FulfillmentStatus::Processing)
        ->assertSessionHasErrors(['orders' => 'Select at least one order.']);

    bulkMove($this->batch, [$order], FulfillmentStatus::Cancelled)
        ->assertSessionHasErrors('status');

    expect($order->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Pending);
});

test('the order page shows the buyer, items, and payments', function () {
    $order = Order::factory()->for($this->batch)->create([
        'code' => 'K7Q3MX',
        'customer_name' => 'Citra Dewi',
        'customer_whatsapp' => '6281234567890',
        'shipping_address' => 'Jl. Melati 5, Bandung',
        'subtotal' => 190000,
    ]);
    OrderItem::factory()->for($order)->create(['item_name' => 'Kit Kat Jepang (Sake)', 'qty' => 2, 'unit_price' => 95000]);

    $this->get(route('orders.show', $order))
        ->assertOk()
        ->assertSeeInOrder(['Order K7Q3MX', 'Start processing', 'Citra Dewi', 'https://wa.me/6281234567890', 'Jl. Melati 5, Bandung'])
        ->assertSeeInOrder(['Kit Kat Jepang (Sake)', '2 × Rp 95.000', 'Rp 190.000', 'Still due', 'Rp 190.000'])
        ->assertSee('No payment yet.');
});

test('an unpaid order cannot be shipped from the order page', function (PaymentStatus $paymentStatus) {
    $order = Order::factory()->for($this->batch)->create([
        'payment_status' => $paymentStatus,
        'fulfillment_status' => FulfillmentStatus::Ready,
    ]);

    $this->get(route('orders.show', $order))
        ->assertSee('is still due. The order ships once it is fully paid.')
        ->assertDontSee('Mark shipped');

    $this->from(route('orders.show', $order))
        ->patch(route('orders.status', $order), ['status' => 'shipped', 'tracking_number' => 'JNE123'])
        ->assertSessionHasErrors(['fulfillment_status' => 'An order must be fully paid before it ships.']);

    expect($order->refresh())
        ->fulfillment_status->toBe(FulfillmentStatus::Ready)
        ->tracking_number->toBeNull();
})->with([PaymentStatus::Unpaid, PaymentStatus::DpPaid]);

test('a paid order ships with its tracking number', function () {
    $order = Order::factory()->for($this->batch)->paid()->create(['code' => 'K7Q3MX', 'fulfillment_status' => FulfillmentStatus::Ready]);

    $this->get(route('orders.show', $order))->assertSee(['Tracking number (optional)', 'Mark shipped']);

    $this->from(route('orders.show', $order))
        ->patch(route('orders.status', $order), ['status' => 'shipped', 'tracking_number' => ' JNE0012345 '])
        ->assertRedirect(route('orders.show', $order))
        ->assertSessionHas('status', 'Order K7Q3MX is now shipped.');

    expect($order->refresh())
        ->fulfillment_status->toBe(FulfillmentStatus::Shipped)
        ->tracking_number->toBe('JNE0012345');
});

test('the seller corrects or removes the tracking number', function () {
    $order = Order::factory()->for($this->batch)->paid()->create([
        'fulfillment_status' => FulfillmentStatus::Shipped,
        'tracking_number' => 'JNE-TYPO',
    ]);

    $this->patch(route('orders.tracking-number', $order), ['tracking_number' => 'JNE0012345'])
        ->assertSessionHas('status', 'Tracking number saved.');
    expect($order->refresh()->tracking_number)->toBe('JNE0012345');

    $this->patch(route('orders.tracking-number', $order), ['tracking_number' => ''])
        ->assertSessionHas('status', 'Tracking number removed.');
    expect($order->refresh()->tracking_number)->toBeNull();

    $this->patch(route('orders.tracking-number', $order), ['tracking_number' => str_repeat('A', 101)])
        ->assertSessionHasErrors(['tracking_number' => 'The tracking number field must not be greater than 100 characters.']);

    $order->update(['fulfillment_status' => FulfillmentStatus::Ready]);
    $this->patch(route('orders.status', $order), ['status' => FulfillmentStatus::Shipped->value, 'tracking_number' => str_repeat('A', 101)])
        ->assertSessionHasErrors(['tracking_number' => 'The tracking number field must not be greater than 100 characters.']);
});

test('the seller cancels a paid order, then marks it refunded', function () {
    $order = Order::factory()->for($this->batch)->create([
        'code' => 'K7Q3MX',
        'subtotal' => 200000,
        'amount_paid' => 100000,
        'payment_status' => PaymentStatus::DpPaid,
        'fulfillment_status' => FulfillmentStatus::Processing,
    ]);

    $this->get(route('orders.show', $order))
        ->assertSee('The buyer has paid Rp 100.000; you send it back yourself, then mark the order refunded.');

    $this->patch(route('orders.status', $order), ['status' => 'cancelled'])
        ->assertSessionHas('status', 'Order K7Q3MX is now cancelled.');

    $this->get(route('orders.show', $order))
        ->assertSee(['The buyer paid Rp 100.000. Send it back to them, then mark the order refunded.', 'Mark refunded'])
        ->assertDontSee('Cancel order');

    $this->patch(route('orders.refund', $order))
        ->assertSessionHas('status', 'Order K7Q3MX is marked refunded.');

    expect($order->refresh())
        ->payment_status->toBe(PaymentStatus::Refunded)
        ->fulfillment_status->toBe(FulfillmentStatus::Cancelled);

    $this->get(route('orders.show', $order))->assertSee('This order is cancelled and refunded.');
});

test('an order cannot be marked refunded unless it is cancelled with money paid', function () {
    $active = Order::factory()->for($this->batch)->paid()->create();
    $nothingPaid = Order::factory()->for($this->batch)->create(['fulfillment_status' => FulfillmentStatus::Cancelled]);

    $this->patch(route('orders.refund', $active))
        ->assertSessionHasErrors(['order' => 'Cancel the order before you mark it refunded.']);
    $this->patch(route('orders.refund', $nothingPaid))
        ->assertSessionHasErrors(['order' => 'This order has no payment to refund.']);

    expect($active->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($nothingPaid->refresh()->payment_status)->toBe(PaymentStatus::Unpaid);

    $this->get(route('orders.show', $nothingPaid))
        ->assertSee('Nothing was paid, so there is nothing to refund.')
        ->assertDontSee('Mark refunded');
});

test('order steps move one at a time from the order page', function () {
    $order = Order::factory()->for($this->batch)->paid()->create();

    $this->patch(route('orders.status', $order), ['status' => 'processing']);
    $this->get(route('orders.show', $order))->assertSee('Mark ready');

    $this->patch(route('orders.status', $order), ['status' => 'shipped'])
        ->assertSessionHasErrors(['fulfillment_status' => 'An order that is processing cannot move to shipped.']);

    $this->patch(route('orders.status', $order), ['status' => 'ready']);
    $this->patch(route('orders.status', $order), ['status' => 'shipped']);
    $this->get(route('orders.show', $order))->assertSee(['Mark completed', 'Tracking number']);

    $this->patch(route('orders.status', $order), ['status' => 'completed']);
    $this->get(route('orders.show', $order))
        ->assertSee('This order is completed. Nothing left to do.')
        ->assertDontSee('Cancel order');

    expect($order->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Completed);
});

test('the payment filter leaves out Expired, which no order can have yet', function () {
    Order::factory()->for($this->batch)->create();

    $this->get(route('batches.orders.index', $this->batch))
        ->assertSee('value="refunded"', false)
        ->assertDontSee('value="expired"', false);
});

test('the search finds an order by the last digits of its WhatsApp number', function () {
    Order::factory()->for($this->batch)->create(['code' => 'K7Q3MX', 'customer_whatsapp' => '6281234568765']);

    $this->get(route('batches.orders.index', [$this->batch, 'search' => '8765']))->assertSee('K7Q3MX');
});

test('an order that has not shipped takes no tracking number', function () {
    $order = Order::factory()->for($this->batch)->paid()->create(['fulfillment_status' => FulfillmentStatus::Ready]);

    $this->patch(route('orders.tracking-number', $order), ['tracking_number' => 'JNE0012345'])
        ->assertSessionHasErrors(['tracking_number' => 'Only an order that has shipped has a tracking number.']);

    expect($order->refresh()->tracking_number)->toBeNull();
});

test('a cancelled order shows nothing still due to the seller', function () {
    $order = Order::factory()->for($this->batch)->create(['subtotal' => 90000]);
    $this->get(route('orders.show', $order))->assertSee('Still due');

    $order->updateFulfillmentStatus(FulfillmentStatus::Cancelled);
    $this->get(route('orders.show', $order))->assertDontSee('Still due');

    $inCancelledPo = Order::factory()->for(Batch::factory()->for($this->batch->store)->create(['status' => BatchStatus::Cancelled]))->create();
    $this->get(route('orders.show', $inCancelledPo))->assertDontSee('Still due');
});

test('the seller can copy the buyer\'s order link', function () {
    $order = Order::factory()->for($this->batch)->create();

    $this->get(route('orders.show', $order))->assertSee(URL::signedRoute('orders.track', $order));
});

test('moving every order of the last page shows the page before it, with the result', function () {
    Order::factory()->count(26)->for($this->batch)->create();
    $last = $this->batch->orders()->oldest('id')->firstOrFail();
    $page = fn (int $page) => route('batches.orders.index', ['batch' => $this->batch, 'fulfillment' => 'pending', 'page' => $page]);

    $this->from($page(2))->followingRedirects()
        ->patch(route('batches.orders.status', $this->batch), ['orders' => [$last->id], 'status' => 'processing'])
        ->assertOk()
        ->assertSee(['1 order moved to Processing.', '25 orders match these filters'])
        ->assertDontSee('No orders match');
});
