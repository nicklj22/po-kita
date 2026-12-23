<?php

use App\Actions\PlaceOrder;
use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Spatie\SimpleExcel\SimpleExcelReader;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-24 10:00');

    $this->batch = Batch::factory()->open()->create(['payment_window_hours' => 24]);
    $this->product = Product::factory()->for($this->batch)->create(['price' => 50000, 'quota' => 2]);
    $this->seller = $this->batch->store->user;

    $this->order = fn (int $qty = 1): Order => app(PlaceOrder::class)(
        $this->batch,
        [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => $qty]],
        ['customer_name' => 'Rani', 'customer_whatsapp' => '6281234567890', 'customer_email' => 'rani@example.com', 'shipping_address' => 'Jl. Mawar No. 5'],
    );

    $this->remaining = fn (): ?int => Product::withHeldQuantity()->findOrFail($this->product->id)->remainingQuota();
});

test('an unpaid order past its deadline releases its quota before any job runs', function () {
    $order = ($this->order)(2);

    expect($order->payment_due_at?->toDateTimeString())->toBe('2026-12-25 10:00:00');

    $this->travelTo('2026-12-25 09:59:59');
    expect(($this->remaining)())->toBe(0)
        ->and(fn () => ($this->order)())->toThrow(ValidationException::class, 'is sold out');

    $this->travelTo('2026-12-25 10:00:00');
    expect(($this->remaining)())->toBe(2)
        ->and($order->fresh()?->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and(($this->order)(2)->exists)->toBeTrue();
});

test('an order from a batch without a time limit never expires', function () {
    $this->batch->update(['payment_window_hours' => null]);
    $order = ($this->order)(2);

    $this->travel(60)->days();
    $this->artisan('orders:expire-unpaid')->expectsOutputToContain('No unpaid orders to expire.');

    expect($order->payment_due_at)->toBeNull()
        ->and($order->fresh()?->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and(($this->remaining)())->toBe(0);
});

test('an order the seller started keeps its items past the deadline', function () {
    ($this->order)(2)->updateFulfillmentStatus(FulfillmentStatus::Processing);

    $this->travelTo('2026-12-26 10:00');

    expect(($this->remaining)())->toBe(0);
});

test('an expired order owes nothing in the export', function () {
    ($this->order)(2);
    $this->travelTo('2026-12-25 10:00');

    $file = $this->actingAs($this->seller)->get(route('batches.export', [$this->batch, 'orders', 'xlsx']))->assertOk()->baseResponse->getFile()->getPathname();
    $row = SimpleExcelReader::create($file)->getRows()->first();

    expect($row)->toMatchArray(['Payment' => 'Expired', 'Due (Rp)' => 0]);
});

test('the hourly job marks only overdue unpaid orders expired', function () {
    $this->product->update(['quota' => null]);
    $overdue = ($this->order)();
    $paid = ($this->order)();
    $paid->recordPayment(Payment::factory()->for($paid)->create(['amount' => 50000]));
    $started = ($this->order)();
    $started->updateFulfillmentStatus(FulfillmentStatus::Processing);
    $proofSent = ($this->order)();
    $proofSent->startPayment('proofs/rani.jpg');

    $this->travelTo('2026-12-25 09:00');
    $recent = ($this->order)();

    $this->travelTo('2026-12-25 10:30');
    $this->artisan('orders:expire-unpaid')->expectsOutputToContain('Expired 1 unpaid order.')->assertSuccessful();

    expect($overdue->fresh()?->payment_status)->toBe(PaymentStatus::Expired)
        ->and($paid->fresh()?->payment_status)->toBe(PaymentStatus::Paid)
        ->and($started->fresh()?->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($proofSent->fresh()?->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($recent->fresh()?->payment_status)->toBe(PaymentStatus::Unpaid);
});

test('opening the order page expires an overdue order and offers a new one', function () {
    PaymentMethod::factory()->for($this->batch->store)->create();
    $order = ($this->order)();

    $this->get(URL::signedRoute('orders.track', $order))->assertSee('25 Dec 2026, 10:00 WIB')->assertSee('Send proof');

    $this->travelTo('2026-12-25 10:01');

    $this->get(URL::signedRoute('orders.track', $order))
        ->assertOk()
        ->assertSee('This order expired because it was not paid in time.')
        ->assertSee('Order again')
        ->assertDontSee('Send proof')
        ->assertDontSee('Still to pay');

    expect($order->fresh()?->payment_status)->toBe(PaymentStatus::Expired);
});

test('an overdue order takes no transfer proof', function () {
    $order = ($this->order)();
    $this->travelTo('2026-12-25 10:00');

    expect(fn () => $order->startPayment('proofs/rani.jpg'))->toThrow(ValidationException::class, 'This order has expired')
        ->and($order->payments()->count())->toBe(0);
});

test('a proof sent in time keeps the order, even when the seller approves it after the deadline', function () {
    $order = ($this->order)(2);
    $this->travelTo('2026-12-25 09:50');
    $payment = $order->startPayment('proofs/rani.jpg');

    $this->travelTo('2026-12-26 08:00');
    expect(($this->remaining)())->toBe(0);

    expect($payment->approve($this->seller))->toBeTrue()
        ->and($order->fresh()?->payment_status)->toBe(PaymentStatus::Paid);
});

test('a rejected proof gives the buyer a full payment window again', function () {
    $order = ($this->order)(2);
    $payment = $order->startPayment('proofs/rani.jpg');

    $this->travelTo('2026-12-26 08:00');
    $payment->reject($this->seller, 'Blurry');

    expect($order->fresh()?->payment_due_at?->toDateTimeString())->toBe('2026-12-27 08:00:00')
        ->and(($this->remaining)())->toBe(0);

    $this->travelTo('2026-12-27 08:00');
    expect(($this->remaining)())->toBe(2);
});

test('a rejected proof leaves no time limit when the seller removed it', function () {
    $order = ($this->order)(2);
    $payment = $order->startPayment('proofs/rani.jpg');
    $this->batch->update(['payment_window_hours' => null]);

    $this->travelTo('2026-12-26 08:00');
    $payment->reject($this->seller, 'Blurry');

    expect($order->fresh()?->payment_due_at)->toBeNull()
        ->and(($this->remaining)())->toBe(0);
});

test('an overdue order keeps its fee and its items, before anything marks it expired', function () {
    $order = ($this->order)();
    $order->forceFill(['shipping_fee' => null])->save();
    $this->travelTo('2026-12-25 10:00');
    Notification::fake();

    expect(fn () => $order->setShippingFee(15000))->toThrow(ValidationException::class, 'can no longer change')
        ->and(fn () => $order->setUnavailable([$order->items()->firstOrFail()->id => 1]))->toThrow(ValidationException::class, 'can no longer change');
    Notification::assertNothingSent();
});

test('an expired order cannot move forward, and its page asks the seller for nothing', function () {
    $order = ($this->order)();
    $this->travelTo('2026-12-25 10:00');

    expect(fn () => $order->updateFulfillmentStatus(FulfillmentStatus::Processing))->toThrow(ValidationException::class, 'This order expired');

    $page = fn () => $this->actingAs($this->seller)->get(route('orders.show', $order))
        ->assertSee('The buyer did not pay before 25 Dec 2026, 10:00 WIB')
        ->assertDontSee(['Still due', 'Start processing', 'Cancel order', 'This PO was cancelled']);
    $page();

    $this->batch->forceFill(['status' => BatchStatus::Cancelled])->save();
    $page();
});

test('the seller sets the time to pay, and buyers see it at checkout', function () {
    $form = fn (mixed $hours) => ['title' => 'PO Baru', 'opens_at' => '2026-12-24T10:00', 'closes_at' => '2026-12-31T10:00', 'dp_type' => 'none', 'payment_window_hours' => $hours];

    $this->actingAs($this->seller)->post(route('batches.store'), $form(0))->assertSessionHasErrors('payment_window_hours');
    $this->actingAs($this->seller)->post(route('batches.store'), $form(169))->assertSessionHasErrors('payment_window_hours');
    $this->actingAs($this->seller)->post(route('batches.store'), $form(''))->assertSessionHasNoErrors();
    expect(Batch::latest('id')->firstOrFail()->payment_window_hours)->toBeNull();

    $this->actingAs($this->seller)->put(route('batches.update', $this->batch), [...$form(36), 'slug' => 'po-lama'])->assertSessionHasNoErrors();
    $this->actingAs($this->seller)->get(route('batches.show', $this->batch))->assertSee('Unpaid orders expire after 36 hours.');

    $this->withSession(["carts.{$this->batch->id}" => [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 1]]])
        ->get(route('checkout.create', $this->batch->fresh()))
        ->assertSee('Pay within 36 hours, or the order expires.');
});

test('the orders list shows an overdue order as expired', function () {
    ($this->order)();
    $this->travelTo('2026-12-25 10:00');

    $this->actingAs($this->seller)->get(route('batches.orders.index', [$this->batch, 'payment' => 'expired']))->assertSee('Rani');
});
