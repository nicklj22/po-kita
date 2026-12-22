<?php

use App\Enums\FulfillmentStatus;
use App\Enums\OrderEventType;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Notification::fake();
    Storage::fake('private');

    $this->batch = Batch::factory()->open()->create(['flat_shipping_fee' => 15000]);
    $this->seller = $this->batch->store->user;
    $this->seller->update(['name' => 'Rara Anindita']);

    $this->types = fn (Order $order) => $order->events()->oldest('id')->pluck('type')->all();
});

test('every step from checkout to delivery is written down with its time and actor', function () {
    $this->freezeTime();
    $product = Product::factory()->for($this->batch)->create(['price' => 50000]);

    $this->post(route('checkout.store', $this->batch), [
        'items' => [['product_id' => $product->id, 'qty' => 2]],
        'customer_name' => 'Rani',
        'customer_whatsapp' => '081234567890',
        'delivery_method' => 'shipping',
        'shipping_address' => 'Jl. Mawar No. 5',
    ])->assertSessionHasNoErrors();

    $order = Order::sole();
    $this->post(URL::signedRoute('orders.payments.manual', $order), ['proof' => UploadedFile::fake()->image('transfer.jpg')]);

    $this->actingAs($this->seller)->patch(route('payments.approve', Payment::sole()))->assertSessionHasNoErrors();

    foreach (['processing', 'ready', 'shipped', 'completed'] as $status) {
        $this->patch(route('orders.status', $order), ['status' => $status])->assertSessionHasNoErrors();
    }

    expect($order->events()->oldest('id')->get()->map(fn (OrderEvent $event) => [$event->type, $event->amount, $event->user_id])->all())->toBe([
        [OrderEventType::Placed, 115000, null],
        [OrderEventType::ProofSent, 115000, null],
        [OrderEventType::PaymentReceived, 115000, $this->seller->id],
        [OrderEventType::Processing, null, $this->seller->id],
        [OrderEventType::Ready, null, $this->seller->id],
        [OrderEventType::Shipped, null, $this->seller->id],
        [OrderEventType::Completed, null, $this->seller->id],
    ])->and($order->events()->first()->created_at)->toEqual(now()->startOfSecond());
});

test('the seller sees who did what, and the buyer sees the same steps without names', function () {
    $order = Order::factory()->for($this->batch)->create();
    $order->logEvent(OrderEventType::Placed, 100000, at: now()->subDays(2));
    $order->logEvent(OrderEventType::ProofRejected, 100000, 'Foto buram', $this->seller->id, now()->subDay());
    $order->logEvent(OrderEventType::Expired);

    $this->actingAs($this->seller)->get(route('orders.show', $order))
        ->assertOk()
        ->assertSeeInOrder(['Order history', 'Order expired', 'automatic', 'Transfer proof rejected: Foto buram', 'Rara Anindita', 'Order placed for Rp 100.000', 'buyer']);

    $this->get(URL::signedRoute('orders.track', $order))
        ->assertOk()
        ->assertSeeInOrder(['Order history', 'Order expired', 'Transfer proof rejected: Foto buram', 'Order placed for Rp 100.000'])
        ->assertDontSee('Rara Anindita')
        ->assertDontSee('automatic');
});

test('a rejected proof, a new shipping fee and a refund are written down', function () {
    $this->actingAs($this->seller);
    $order = Order::factory()->for($this->batch)->create(['subtotal' => 100000, 'shipping_fee' => null]);
    $payment = Payment::factory()->for($order)->create(['amount' => 100000]);

    $this->patch(route('payments.reject', $payment), ['reason' => 'Nominal salah'])->assertSessionHasNoErrors();
    $this->patch(route('orders.shipping-fee', $order), ['shipping_fee' => 18000])->assertSessionHasNoErrors();
    $this->patch(route('orders.shipping-fee', $order), ['shipping_fee' => 18000])->assertSessionHasNoErrors();

    $order->refresh()->recordPayment(Payment::factory()->for($order)->create(['amount' => 118000]));
    $order->updateFulfillmentStatus(FulfillmentStatus::Cancelled);
    $order->markRefunded('refunds/a.jpg');

    expect($order->events()->oldest('id')->get()->map(fn (OrderEvent $event) => [$event->type, $event->amount, $event->message])->all())->toBe([
        [OrderEventType::ProofRejected, 100000, 'Nominal salah'],
        [OrderEventType::ShippingFeeSet, 18000, null],
        [OrderEventType::PaymentReceived, 118000, null],
        [OrderEventType::Cancelled, null, null],
        [OrderEventType::Refunded, 118000, null],
    ])->and($order->events()->whereNotIn('type', [OrderEventType::PaymentReceived])->pluck('user_id')->unique()->all())->toBe([$this->seller->id]);
});

test('an order expires in its history at its deadline, not when somebody looked', function () {
    $order = Order::factory()->for($this->batch)->create(['payment_due_at' => now()->subHours(5)->startOfSecond()]);

    $order->expireIfOverdue();

    expect($order->events()->sole())
        ->type->toBe(OrderEventType::Expired)
        ->user_id->toBeNull()
        ->created_at->toEqual($order->payment_due_at);
});

test('a refused change leaves no line in the history', function () {
    $order = Order::factory()->for($this->batch)->create();

    expect(fn () => $order->updateFulfillmentStatus(FulfillmentStatus::Completed))->toThrow(ValidationException::class);

    expect(($this->types)($order))->toBe([]);
    $this->get(URL::signedRoute('orders.track', $order))->assertOk()->assertDontSee('Order history');
});

test('orders from before the history start with what is known about them', function () {
    $order = Order::factory()->for($this->batch)->create(['subtotal' => 100000, 'shipping_fee' => 15000, 'created_at' => '2026-12-01 09:00:00']);
    $sellerId = $this->seller->id;
    Payment::factory()->for($order)->create(['amount' => 115000, 'status' => 'rejected', 'proof_path' => 'proofs/a.jpg', 'rejection_reason' => 'Buram', 'verified_by' => $sellerId, 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 11:00:00']);
    Payment::factory()->for($order)->create(['amount' => 115000, 'status' => 'paid', 'proof_path' => null, 'verified_by' => null, 'paid_at' => '2026-12-02 08:00:00', 'created_at' => '2026-12-02 07:59:00']);
    Payment::factory()->for($order)->create(['amount' => 115000, 'status' => 'pending', 'proof_path' => 'proofs/b.jpg', 'created_at' => '2026-12-03 08:00:00']);

    (require database_path('migrations/2026_12_23_120000_create_order_events_table.php'))->fillFromExistingOrders();

    expect($order->events()->oldest('id')->get()->map(fn (OrderEvent $event) => [$event->type->value, $event->amount, $event->user_id, $event->message, (string) $event->created_at])->all())->toBe([
        ['placed', 115000, null, null, '2026-12-01 09:00:00'],
        ['proof_sent', 115000, null, null, '2026-12-01 10:00:00'],
        ['proof_rejected', 115000, $sellerId, 'Buram', '2026-12-01 11:00:00'],
        ['payment_received', 115000, null, null, '2026-12-02 08:00:00'],
        ['proof_sent', 115000, null, null, '2026-12-03 08:00:00'],
    ]);
});
