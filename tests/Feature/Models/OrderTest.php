<?php

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

test('active orders exclude expired, refunded, and cancelled orders', function () {
    $unpaid = Order::factory()->create();
    $dpPaid = Order::factory()->create(['payment_status' => PaymentStatus::DpPaid]);
    $paid = Order::factory()->paid()->create(['fulfillment_status' => FulfillmentStatus::Shipped]);

    Order::factory()->create(['payment_status' => PaymentStatus::Expired]);
    Order::factory()->create(['payment_status' => PaymentStatus::Refunded]);
    Order::factory()->create(['fulfillment_status' => FulfillmentStatus::Cancelled]);

    expect(Order::active()->pluck('id')->all())
        ->toEqualCanonicalizing([$unpaid->id, $dpPaid->id, $paid->id]);
});

test('amount due is the subtotal minus the amount paid', function () {
    $order = Order::factory()->create(['subtotal' => 150000, 'amount_paid' => 50000]);

    expect($order->amountDue())->toBe(100000);
});

test('order, item, and payment amounts cannot be mass-assigned', function () {
    expect(new Order(['subtotal' => 1, 'dp_amount' => 1]))
        ->subtotal->toBeNull()
        ->dp_amount->toBe(0)
        ->and((new OrderItem(['unit_price' => 1]))->unit_price)->toBeNull()
        ->and((new Payment(['amount' => 1]))->amount)->toBeNull();
});

test('the paid factory state matches a custom subtotal', function () {
    $order = Order::factory()->paid()->make(['subtotal' => 150000]);

    expect($order->amount_paid)->toBe(150000);
});

test('recording payments moves the order from unpaid to DP paid to paid', function () {
    $order = Order::factory()->create(['subtotal' => 200000, 'dp_amount' => 50000]);
    $dp = Payment::factory()->for($order)->create(['type' => PaymentType::Dp, 'amount' => 50000]);

    $order->recordPayment($dp);

    expect($order->refresh())
        ->payment_status->toBe(PaymentStatus::DpPaid)
        ->amount_paid->toBe(50000);
    expect($dp->refresh())
        ->status->toBe(PaymentAttemptStatus::Paid)
        ->paid_at->not->toBeNull();

    $order->recordPayment(Payment::factory()->for($order)->create(['type' => PaymentType::Final, 'amount' => $order->amountDue()]));

    expect($order->refresh())
        ->payment_status->toBe(PaymentStatus::Paid)
        ->amountDue()->toBe(0);
});

test('a payment confirmed twice is counted once', function () {
    $order = Order::factory()->create(['subtotal' => 200000]);
    $payment = Payment::factory()->for($order)->create(['amount' => 50000]);
    $retry = Payment::findOrFail($payment->id);

    $order->recordPayment($payment);
    $order->recordPayment($retry);

    expect($order->refresh()->amount_paid)->toBe(50000);
});

test('payments confirmed by separate requests both count', function () {
    $order = Order::factory()->create(['subtotal' => 200000]);
    [$first, $second] = Payment::factory()->for($order)->count(2)->create(['amount' => 50000]);
    $otherRequestsCopy = Order::findOrFail($order->id);

    $order->recordPayment($first);
    $otherRequestsCopy->recordPayment($second);

    expect($order->refresh()->amount_paid)->toBe(100000);
});

test('a payment from another order is not recorded', function () {
    $order = Order::factory()->create();

    $order->recordPayment(Payment::factory()->create());
})->throws(ModelNotFoundException::class);

test('fulfilment moves one step at a time', function () {
    $order = Order::factory()->paid()->create();

    foreach ([FulfillmentStatus::Processing, FulfillmentStatus::Ready, FulfillmentStatus::Shipped, FulfillmentStatus::Completed] as $status) {
        $order->updateFulfillmentStatus($status);
    }

    expect($order->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Completed);
});

test('fulfilment cannot skip a step', function () {
    $order = Order::factory()->paid()->create();

    $order->updateFulfillmentStatus(FulfillmentStatus::Ready);
})->throws(ValidationException::class);

test('an order cannot ship until it is fully paid', function (PaymentStatus $paymentStatus) {
    $order = Order::factory()->create([
        'payment_status' => $paymentStatus,
        'fulfillment_status' => FulfillmentStatus::Ready,
    ]);

    expect(fn () => $order->updateFulfillmentStatus(FulfillmentStatus::Shipped))
        ->toThrow(ValidationException::class);

    expect($order->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Ready);
})->with([PaymentStatus::Unpaid, PaymentStatus::DpPaid]);

test('an order can be cancelled until it ships', function () {
    $ready = Order::factory()->create(['fulfillment_status' => FulfillmentStatus::Ready]);
    $shipped = Order::factory()->paid()->create(['fulfillment_status' => FulfillmentStatus::Shipped]);

    $ready->updateFulfillmentStatus(FulfillmentStatus::Cancelled);

    expect($ready->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Cancelled);
    expect(fn () => $shipped->updateFulfillmentStatus(FulfillmentStatus::Cancelled))
        ->toThrow(ValidationException::class);
});

test('committed orders have the down payment or the full amount and are still active', function () {
    $dpPaid = Order::factory()->create(['payment_status' => PaymentStatus::DpPaid]);
    $paid = Order::factory()->paid()->create(['fulfillment_status' => FulfillmentStatus::Completed]);

    Order::factory()->create();
    Order::factory()->paid()->create(['fulfillment_status' => FulfillmentStatus::Cancelled]);
    Order::factory()->create(['payment_status' => PaymentStatus::Refunded, 'fulfillment_status' => FulfillmentStatus::Cancelled]);
    Order::factory()->create(['payment_status' => PaymentStatus::Expired]);

    expect(Order::committed()->pluck('id')->all())->toEqualCanonicalizing([$dpPaid->id, $paid->id]);
});

test('a stale copy cannot move an order that changed since it was loaded', function () {
    $order = Order::factory()->paid()->create(['fulfillment_status' => FulfillmentStatus::Ready]);
    $otherTabsCopy = Order::findOrFail($order->id);

    $order->updateFulfillmentStatus(FulfillmentStatus::Cancelled);

    expect(fn () => $otherTabsCopy->updateFulfillmentStatus(FulfillmentStatus::Shipped))
        ->toThrow(ValidationException::class, 'An order that is cancelled cannot move to shipped.');
    expect($order->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Cancelled);
});

test('asking for the rest checks the current payment status', function () {
    $order = Order::factory()->create([
        'subtotal' => 200000,
        'amount_paid' => 100000,
        'payment_status' => PaymentStatus::DpPaid,
        'fulfillment_status' => FulfillmentStatus::Processing,
    ]);
    $staleCopy = Order::findOrFail($order->id);

    $order->recordPayment(Payment::factory()->for($order)->create(['type' => PaymentType::Final, 'amount' => 100000]));

    expect(fn () => $staleCopy->requestFinalPayment())
        ->toThrow(ValidationException::class, 'Only an order with a paid down payment can be asked for the rest.');
    expect($order->refresh()->fulfillment_status)->toBe(FulfillmentStatus::Processing);
});

test('only a cancelled order with money paid can be marked refunded', function () {
    $active = Order::factory()->paid()->create();
    $nothingPaid = Order::factory()->create(['fulfillment_status' => FulfillmentStatus::Cancelled]);
    $refunded = Order::factory()->create([
        'amount_paid' => 50000,
        'payment_status' => PaymentStatus::Refunded,
        'fulfillment_status' => FulfillmentStatus::Cancelled,
    ]);

    expect(fn () => $active->markRefunded('refunds/a.jpg'))->toThrow(ValidationException::class, 'Cancel the order before you mark it refunded.')
        ->and(fn () => $nothingPaid->markRefunded('refunds/a.jpg'))->toThrow(ValidationException::class, 'This order has no payment to refund.')
        ->and(fn () => $refunded->markRefunded('refunds/a.jpg'))->toThrow(ValidationException::class, 'This order has no payment to refund.');

    expect($active->refresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($nothingPaid->refresh()->payment_status)->toBe(PaymentStatus::Unpaid);

    $cancelled = Order::factory()->create([
        'amount_paid' => 50000,
        'payment_status' => PaymentStatus::DpPaid,
        'fulfillment_status' => FulfillmentStatus::Cancelled,
    ]);
    $cancelled->markRefunded('refunds/a.jpg');

    expect($cancelled->refresh()->payment_status)->toBe(PaymentStatus::Refunded);
});

test('a payment confirmed after a refund has to go back too', function () {
    $order = Order::factory()->create([
        'subtotal' => 200000,
        'amount_paid' => 100000,
        'payment_status' => PaymentStatus::Refunded,
        'fulfillment_status' => FulfillmentStatus::Cancelled,
    ]);
    $late = Payment::factory()->for($order)->create(['type' => PaymentType::Final, 'amount' => 100000]);

    $order->recordPayment($late);

    expect($order->refresh())
        ->payment_status->toBe(PaymentStatus::DpPaid)
        ->fulfillment_status->toBe(FulfillmentStatus::Cancelled)
        ->refundOwed()->toBe(100000)
        ->and($late->refresh()->status)->toBe(PaymentAttemptStatus::Paid);
});
