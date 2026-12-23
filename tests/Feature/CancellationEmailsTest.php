<?php

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use App\Notifications\OrderCancelled;
use App\Notifications\PaymentConfirmed;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Notification::fake();

    $this->batch = Batch::factory()->open()->for(Store::factory()->create(['name' => 'Titip Rara']))->create(['title' => 'PO Snack']);
    $this->makeOrder = fn (array $attributes = []): Order => Order::factory()->for($this->batch)->create(['subtotal' => 200000, ...$attributes]);
    $this->actingAs($this->batch->store->user);

    $this->cancelOrder = fn (Order $order) => $this->patch(route('orders.status', $order), ['status' => 'cancelled'])->assertSessionHasNoErrors();
    $this->cancelBatch = fn () => $this->patch(route('batches.status', $this->batch), ['status' => 'cancelled'])->assertSessionHasNoErrors();
    // The lines of the one email the buyer got, built like the queue does: from the order as it is now.
    $this->lines = fn (Order $order): array => Notification::sent($order, OrderCancelled::class)->sole()->toMail($order->fresh())->introLines;
});

test('cancelling an order emails the buyer, with the money that comes back', function () {
    $order = ($this->makeOrder)(['code' => 'K7Q3MX', 'customer_name' => 'Siti', 'dp_amount' => 50000, 'amount_paid' => 50000, 'payment_status' => PaymentStatus::DpPaid]);

    ($this->cancelOrder)($order);

    $mail = Notification::sent($order, OrderCancelled::class)->sole()->toMail($order->fresh());
    expect($mail->subject)->toBe('Order K7Q3MX was cancelled')
        ->and($mail->greeting)->toBe('Hi Siti,')
        ->and($mail->introLines)->toBe([
            'Titip Rara cancelled your order K7Q3MX.',
            'You paid Rp 50.000. Titip Rara sends it back to you, and the transfer proof will be on your order page.',
        ])
        ->and($mail->actionUrl)->toBe(URL::signedRoute('orders.track', $order));
});

test('a buyer who paid nothing is asked not to send money', function () {
    $order = ($this->makeOrder)(['code' => 'K7Q3MX']);

    ($this->cancelOrder)($order);

    expect(($this->lines)($order))->toBe(['Titip Rara cancelled your order K7Q3MX.', 'You have not paid anything, so please don\'t send money for it.']);
});

test('a transfer proof that is still waiting is mentioned', function () {
    $order = ($this->makeOrder)(['code' => 'K7Q3MX']);
    Payment::factory()->for($order)->create();

    ($this->cancelOrder)($order);

    expect(($this->lines)($order))->toBe(['Titip Rara cancelled your order K7Q3MX.', 'The seller still checks the last transfer proof you sent. If that money arrived, you get it back too.']);
});

test('cancelling a PO emails every buyer who still waits for an order, once per order', function () {
    $paid = ($this->makeOrder)(['code' => 'PAID22', 'customer_email' => 'siti@mail.com', 'amount_paid' => 200000, 'payment_status' => PaymentStatus::Paid, 'fulfillment_status' => FulfillmentStatus::Processing]);
    $ready = ($this->makeOrder)(['customer_email' => 'siti@mail.com', 'fulfillment_status' => FulfillmentStatus::Ready]);
    $unpaid = ($this->makeOrder)(['code' => 'NOPAY2']);

    $toldAlready = [
        'shipped' => ($this->makeOrder)(['payment_status' => PaymentStatus::Paid, 'fulfillment_status' => FulfillmentStatus::Shipped]),
        'completed' => ($this->makeOrder)(['payment_status' => PaymentStatus::Paid, 'fulfillment_status' => FulfillmentStatus::Completed]),
        'cancelled' => ($this->makeOrder)(['fulfillment_status' => FulfillmentStatus::Cancelled]),
        'expired' => ($this->makeOrder)(['payment_status' => PaymentStatus::Expired]),
        'overdue' => ($this->makeOrder)()->forceFill(['payment_due_at' => now()->subMinute()]),
        'no email' => ($this->makeOrder)(['customer_email' => null]),
        'another PO' => Order::factory()->create(),
    ];
    $toldAlready['overdue']->save();

    ($this->cancelBatch)();

    foreach ([$paid, $ready, $unpaid] as $order) {
        Notification::assertSentToTimes($order, OrderCancelled::class, 1);
    }
    Notification::assertCount(3);
    expect(($this->lines)($paid))->toBe([
        'Titip Rara cancelled PO Snack, so your order PAID22 stops too.',
        'You paid Rp 200.000. Titip Rara sends it back to you, and the transfer proof will be on your order page.',
    ])->and(($this->lines)($unpaid))->toBe([
        'Titip Rara cancelled PO Snack, so your order NOPAY2 stops too.',
        'You have not paid anything, so please don\'t send money for it.',
    ]);
});

test('closing a PO emails nobody', function () {
    ($this->makeOrder)();

    $this->patch(route('batches.status', $this->batch), ['status' => 'closed'])->assertSessionHasNoErrors();

    Notification::assertNothingSent();
});

test('cancelling the orders of a cancelled PO does not email the buyers again', function () {
    $order = ($this->makeOrder)(['amount_paid' => 50000, 'payment_status' => PaymentStatus::DpPaid]);

    ($this->cancelBatch)();
    ($this->cancelOrder)($order);

    expect($order->fresh()?->fulfillment_status)->toBe(FulfillmentStatus::Cancelled);
    Notification::assertSentToTimes($order, OrderCancelled::class, 1);
});

test('an order that expired is cancelled without an email', function (array $attributes) {
    $order = ($this->makeOrder)();
    $order->forceFill($attributes)->save();

    $order->updateFulfillmentStatus(FulfillmentStatus::Cancelled);

    Notification::assertNothingSent();
})->with([
    'marked' => [['payment_status' => PaymentStatus::Expired]],
    'overdue, not marked yet' => [['payment_due_at' => '2026-12-01 10:00:00']],
]);

test('a proof approved after the refund is money to send back as well', function () {
    $order = ($this->makeOrder)(['dp_amount' => 50000, 'amount_paid' => 50000, 'payment_status' => PaymentStatus::DpPaid, 'fulfillment_status' => FulfillmentStatus::Ready]);
    $final = $order->startPayment('proofs/a.jpg');
    ($this->cancelOrder)($order);
    $order->markRefunded('refunds/a.jpg');

    $this->patch(route('payments.approve', $final))->assertSessionHasNoErrors();

    expect($order->refresh()->refundOwed())->toBe(150000);
    $this->get(route('orders.show', $order))->assertSee('The buyer paid Rp 150.000. Send it back to them, then mark the order refunded.');
    Notification::assertSentTo($order, PaymentConfirmed::class, fn (PaymentConfirmed $mail) => $mail->toMail($order)->introLines[1] === 'This order was cancelled, so Titip Rara will send this money back to you.');

    $order->markRefunded('refunds/b.jpg');
    expect($order->refunds()->pluck('amount')->all())->toBe([50000, 150000])
        ->and($order->refresh()->payment_status)->toBe(PaymentStatus::Refunded)
        ->and($order->refundOwed())->toBe(0);
});

test('the seller is told that buyers get an email', function () {
    $order = ($this->makeOrder)();

    $this->get(route('batches.show', $this->batch))->assertSee('Buyers who are still waiting get an email if they gave an address.');
    $this->get(route('orders.show', $order))->assertSee('The buyer gets an email if they gave an address.');

    $this->batch->forceFill(['status' => BatchStatus::Cancelled])->save();
    $this->get(route('orders.show', $order))->assertDontSee('The buyer gets an email if they gave an address.');
});

test('a mail server that refuses the first buyer does not stop the rest', function () {
    Notification::swap(new ChannelManager(app()));
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    Exceptions::fake();
    ($this->makeOrder)();
    ($this->makeOrder)();

    ($this->cancelBatch)();

    expect($this->batch->fresh()?->status)->toBe(BatchStatus::Cancelled);
    Exceptions::assertReportedCount(2);
});
