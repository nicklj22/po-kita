<?php

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Jobs\Middleware\KeepChangeWhenEmailFails;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use App\Notifications\OrderCancelled;
use App\Notifications\OrderReady;
use App\Notifications\OrderShipped;
use App\Notifications\PaymentConfirmed;
use App\Notifications\PaymentReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;

beforeEach(function () {
    $this->order = Order::factory()
        ->for(Batch::factory()->for(Store::factory()->create(['name' => 'Jastip Demo'])))
        ->create([
            'code' => 'K7Q3MX',
            'customer_name' => 'Siti Aminah',
            'customer_email' => 'siti@mail.com',
            'subtotal' => 200000,
            'dp_amount' => 50000,
        ]);
});

/**
 * @return list<SentMessage>
 */
function sentEmails(): array
{
    return app('mailer')->getSymfonyTransport()->messages()->all();
}

test('a confirmed down payment emails the buyer what is still due', function () {
    Notification::fake();
    $payment = Payment::factory()->for($this->order)->create(['type' => PaymentType::Dp, 'amount' => 50000]);

    $this->order->recordPayment($payment);
    $this->order->recordPayment($payment);

    Notification::assertSentToTimes($this->order, PaymentConfirmed::class, 1);
    Notification::assertSentTo($this->order, PaymentConfirmed::class, function (PaymentConfirmed $notification) {
        $mail = $notification->toMail($this->order->fresh());

        expect($mail->subject)->toBe('Payment received for order K7Q3MX')
            ->and($mail->introLines)->toBe([
                'Jastip Demo received your down payment of Rp 50.000 for order K7Q3MX.',
                'The rest, Rp 150.000, is due once the seller marks your order ready. You will get an email then.',
            ])
            ->and($mail->actionText)->toBe('View your order')
            ->and($mail->actionUrl)->toStartWith(route('orders.track', $this->order).'?signature=');

        return true;
    });
});

test('a full payment email says the order is paid', function () {
    Notification::fake();
    $payment = Payment::factory()->for($this->order)->create(['type' => PaymentType::Full, 'amount' => 200000]);

    $this->order->recordPayment($payment);

    Notification::assertSentTo($this->order, PaymentConfirmed::class, fn (PaymentConfirmed $notification) => $notification->toMail($this->order->fresh())->introLines === [
        'Jastip Demo received your full payment of Rp 200.000 for order K7Q3MX.',
        'Your order is fully paid.',
    ]);
});

test('a buyer without an email gets no email', function () {
    Notification::fake();
    $this->order->update(['customer_email' => null]);
    $this->order->recordPayment(Payment::factory()->for($this->order)->create(['amount' => 50000]));

    Notification::assertNothingSent();
});

test('asking for the rest emails the buyer the amount to pay', function () {
    Notification::fake();
    $this->order->forceFill(['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000])->save();

    $this->order->requestFinalPayment();

    Notification::assertSentToTimes($this->order, OrderReady::class, 1);
    Notification::assertSentTo($this->order, OrderReady::class, function (OrderReady $notification) {
        $mail = $notification->toMail($this->order->fresh());

        expect($mail->subject)->toBe('Order K7Q3MX is ready')
            ->and($mail->introLines)->toBe([
                'Jastip Demo has your order K7Q3MX ready.',
                'Rp 150.000 is still due. The seller ships your order once it is paid.',
            ])
            ->and($mail->actionText)->toBe('Pay Rp 150.000');

        return true;
    });
});

test('an order marked ready before anything is paid asks for the payment due now', function () {
    Notification::fake();
    $this->order->forceFill(['fulfillment_status' => FulfillmentStatus::Processing])->save();
    $noDownPayment = Order::factory()->for($this->order->batch)->create(['customer_email' => 'budi@mail.com', 'subtotal' => 80000, 'fulfillment_status' => FulfillmentStatus::Processing]);

    $this->order->updateFulfillmentStatus(FulfillmentStatus::Ready);
    $noDownPayment->updateFulfillmentStatus(FulfillmentStatus::Ready);

    Notification::assertSentTo($this->order, OrderReady::class, function (OrderReady $notification) {
        $mail = $notification->toMail($this->order->fresh());

        expect($mail->introLines)->toBe([
            'Jastip Demo has your order K7Q3MX ready.',
            'The Rp 50.000 down payment is still due. The seller ships your order once it is fully paid.',
        ])->and($mail->actionText)->toBe('Pay Rp 50.000');

        return true;
    });
    Notification::assertSentTo($noDownPayment, OrderReady::class, fn (OrderReady $notification) => $notification->toMail($noDownPayment->fresh())->actionText === 'Pay Rp 80.000');
});

test('an order marked ready while a proof waits does not ask for the money again', function () {
    Notification::fake();
    $this->order->startPayment('proofs/siti.jpg');
    $this->order->updateFulfillmentStatus(FulfillmentStatus::Processing);

    $this->order->updateFulfillmentStatus(FulfillmentStatus::Ready);

    $mail = Notification::sent($this->order, OrderReady::class)->sole()->toMail($this->order->fresh());
    expect($mail->introLines)->toBe(['Jastip Demo has your order K7Q3MX ready.'])
        ->and($mail->actionText)->toBe('View your order');
});

test('a down payment on an order that is already ready asks for the rest now', function () {
    Notification::fake();
    $this->order->forceFill(['fulfillment_status' => FulfillmentStatus::Ready])->save();
    $payment = Payment::factory()->for($this->order)->create(['type' => PaymentType::Dp, 'amount' => 50000]);

    $this->order->recordPayment($payment);

    Notification::assertSentTo($this->order, PaymentConfirmed::class, function (PaymentConfirmed $notification) {
        $mail = $notification->toMail($this->order->fresh());

        expect($mail->introLines[1])->toBe('Your order is already ready, so the rest, Rp 150.000, is due now. The seller ships it once it is paid.')
            ->and($mail->actionText)->toBe('Pay Rp 150.000')
            ->and($mail->actionUrl)->toStartWith(route('orders.track', $this->order).'?signature=');

        return true;
    });
});

test('money for a cancelled order or PO says the seller will send it back', function () {
    Notification::fake();
    $this->order->forceFill(['fulfillment_status' => FulfillmentStatus::Cancelled])->save();
    $inCancelledPo = Order::factory()->for(Batch::factory()->for($this->order->batch->store)->create(['status' => BatchStatus::Cancelled]))->create(['customer_email' => 'budi@mail.com', 'subtotal' => 200000]);

    $this->order->recordPayment(Payment::factory()->for($this->order)->create(['type' => PaymentType::Dp, 'amount' => 50000]));
    $inCancelledPo->recordPayment(Payment::factory()->for($inCancelledPo)->create(['type' => PaymentType::Full, 'amount' => 200000]));

    Notification::assertSentTo($this->order, PaymentConfirmed::class, fn (PaymentConfirmed $notification) => $notification->toMail($this->order->fresh())->introLines[1]
        === 'This order was cancelled, so Jastip Demo will send this money back to you.');
    Notification::assertSentTo($inCancelledPo, PaymentConfirmed::class, fn (PaymentConfirmed $notification) => $notification->toMail($inCancelledPo->fresh())->introLines[1]
        === 'This PO was cancelled, so Jastip Demo will send this money back to you.');
});

test('a payment email sent late by the queue describes the order as it was when paid', function () {
    Notification::fake();
    $this->order->recordPayment(Payment::factory()->for($this->order)->create(['type' => PaymentType::Dp, 'amount' => 50000]));
    $this->order->recordPayment(Payment::factory()->for($this->order)->create(['type' => PaymentType::Final, 'amount' => 150000]));

    expect($this->order->fresh()->payment_status)->toBe(PaymentStatus::Paid);

    // Serialized like a queued job, so the order and payment are loaded again when the email is built.
    $lines = Notification::sent($this->order, PaymentConfirmed::class)
        ->map(fn (PaymentConfirmed $notification) => unserialize(serialize($notification))->toMail($this->order->fresh())->introLines[1])
        ->all();

    expect($lines)->toBe([
        'The rest, Rp 150.000, is due once the seller marks your order ready. You will get an email then.',
        'Your order is fully paid.',
    ]);
});

test('a paid order that is ready and then shipped emails the buyer twice', function () {
    Notification::fake();
    $this->order->forceFill(['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Processing])->save();

    $this->actingAs($this->order->batch->store->user)
        ->patch(route('orders.status', $this->order), ['status' => 'ready'])
        ->assertSessionHasNoErrors();
    $this->patch(route('orders.status', $this->order), ['status' => 'shipped', 'tracking_number' => 'JNE0099887766'])
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($this->order, OrderReady::class, fn (OrderReady $notification) => $notification->toMail($this->order->fresh())->introLines === [
        'Jastip Demo has your order K7Q3MX ready.',
        'It is fully paid, so it is ready to ship.',
    ]);

    // The queued email reloads the order after the request commits, so it has the tracking number saved after the move.
    Notification::assertSentTo($this->order, OrderShipped::class, fn (OrderShipped $notification) => $notification->toMail($this->order->fresh())->introLines === [
        'Jastip Demo has shipped your order K7Q3MX.',
        'Tracking number: JNE0099887766',
    ]);
});

test('emails are sent only once the change is saved', function () {
    $this->order->forceFill(['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Processing])->save();

    try {
        DB::transaction(function () {
            $this->order->updateFulfillmentStatus(FulfillmentStatus::Ready);

            throw new RuntimeException('Something later in the request failed.');
        });
    } catch (RuntimeException) {
    }

    expect(sentEmails())->toBeEmpty();

    $this->order->updateFulfillmentStatus(FulfillmentStatus::Ready);

    expect(sentEmails())->toHaveCount(1)
        ->and(sentEmails()[0]->getOriginalMessage()->getSubject())->toBe('Order K7Q3MX is ready')
        ->and(sentEmails()[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('siti@mail.com');
});

test('a link typed into a name or tracking number stays plain text in emails', function () {
    // A backslash before each bracket does not undo the escaping; it prints without the backslashes.
    $this->order->batch->store->update(['name' => '\[Jastip Demo\](https://evil.test)']);
    $this->order->update(['customer_name' => '[Verify your account](https://evil.test)', 'tracking_number' => '[JNE1](https://evil.test)']);
    $order = $this->order->fresh();
    $payment = Payment::factory()->for($order)->create(['type' => PaymentType::Dp, 'amount' => 50000]);

    foreach ([new PaymentConfirmed($payment, $order), new OrderReady, new OrderShipped, new OrderCancelled, new PaymentReminder] as $notification) {
        expect((string) $notification->toMail($order)->render())
            ->not->toContain('href="https://evil.test"')
            ->toContain('Hi [Verify your account](https://evil.test),')
            ->toContain('[Jastip Demo](https://evil.test)');
    }

    expect((string) (new OrderShipped)->toMail($order)->render())->toContain('Tracking number: [JNE1](https://evil.test)');
});

test('a mail server that refuses an email does not stop a bulk move', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    Exceptions::fake();
    $orders = Order::factory()->paid()->count(3)->for($this->order->batch)->create(['fulfillment_status' => FulfillmentStatus::Processing]);

    $this->actingAs($this->order->batch->store->user)
        ->patch(route('batches.orders.status', $this->order->batch), ['orders' => $orders->pluck('id')->all(), 'status' => 'ready'])
        ->assertRedirect()
        ->assertSessionHas('status', '3 orders moved to Ready.');

    expect($orders->fresh()->pluck('fulfillment_status')->unique()->all())->toBe([FulfillmentStatus::Ready]);
    Exceptions::assertReportedCount(3);
});

test('a real queue still sees a refused email, so it can try again', function () {
    config(['queue.default' => 'database']);

    (new KeepChangeWhenEmailFails)->handle(new stdClass, fn () => throw new TransportException('refused'));
})->throws(TransportException::class);
