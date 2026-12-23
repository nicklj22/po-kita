<?php

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Notifications\OrderReady;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\SimpleExcel\SimpleExcelReader;

beforeEach(function () {
    Storage::fake('private');
    $this->batch = Batch::factory()->open()->create(['title' => 'PO Batal']);
    $this->order = Order::factory()->for($this->batch)->create([
        'code' => 'K7Q3MX', 'subtotal' => 200000, 'dp_amount' => 50000, 'amount_paid' => 50000, 'payment_status' => PaymentStatus::DpPaid,
    ]);
    $this->batch->updateStatus(BatchStatus::Cancelled);
    $this->actingAs($this->batch->store->user);
});

test('the seller cannot ask for the rest of an order in a cancelled PO', function () {
    Notification::fake();

    $this->get(route('payments.index'))->assertOk()->assertDontSee('K7Q3MX');
    $this->patch(route('orders.final-payment', $this->order))->assertSessionHasErrors('fulfillment_status');

    expect($this->order->fresh()->fulfillment_status)->toBe(FulfillmentStatus::Pending);
    Notification::assertNothingSentTo($this->order, OrderReady::class);
});

test('orders of a cancelled PO cannot be processed, one by one or in bulk', function () {
    $this->patch(route('orders.status', $this->order), ['status' => 'processing'])->assertSessionHasErrors('fulfillment_status');

    $this->patch(route('batches.orders.status', $this->batch), ['orders' => [$this->order->id], 'status' => 'processing'])
        ->assertSessionHas('skipped', [['code' => 'K7Q3MX', 'reason' => 'This PO was cancelled, so its orders can only be cancelled.']]);

    expect($this->order->fresh()->fulfillment_status)->toBe(FulfillmentStatus::Pending);
});

test('the order page of a cancelled PO leads to cancelling and refunding', function () {
    $this->get(route('orders.show', $this->order))
        ->assertOk()
        ->assertSee('This PO was cancelled. Send the Rp 50.000 back to the buyer')
        ->assertDontSee('Start processing');

    $this->patch(route('orders.status', $this->order), ['status' => 'cancelled'])->assertSessionHasNoErrors();
    $this->patch(route('orders.refund', $this->order), ['proof' => UploadedFile::fake()->image('refund.jpg')])->assertSessionHasNoErrors();

    expect($this->order->fresh()->payment_status)->toBe(PaymentStatus::Refunded);
});

test('an order that shipped before the PO was cancelled can still be completed', function () {
    $shipped = Order::factory()->for($this->batch)->paid()->create(['fulfillment_status' => FulfillmentStatus::Shipped]);

    $this->patch(route('orders.status', $shipped), ['status' => 'completed'])->assertSessionHasNoErrors();

    expect($shipped->fresh()->fulfillment_status)->toBe(FulfillmentStatus::Completed);
});

test('the dashboard leaves out orders of a cancelled PO', function () {
    Order::factory()->for($this->batch)->create();

    $response = $this->get(route('dashboard'))->assertOk();

    expect($response->viewData('orderCount'))->toBe(0)
        ->and($response->viewData('unpaidCount'))->toBe(0);
});

test('the order export counts money that went back as not paid', function () {
    $refunded = Order::factory()->for($this->batch)->create(['subtotal' => 80000, 'amount_paid' => 80000, 'payment_status' => PaymentStatus::Refunded, 'fulfillment_status' => FulfillmentStatus::Cancelled]);
    OrderItem::factory()->for($refunded)->create();

    $rows = exportedRows($this->get(route('batches.export', [$this->batch, 'orders', 'xlsx']))->assertOk());
    expect(array_column($rows, 'Paid (Rp)'))->toBe([50000, 0]);

    $this->view('exports.orders', ['batch' => $this->batch, 'orders' => $this->batch->orders()->with('items')->get()])
        ->assertSeeInOrder(['Rp 200.000', 'Rp 50.000', 'Rp 80.000', 'Rp 0', 'Refunded']);
});

test('the order export shows nothing due on cancelled orders', function () {
    $live = Batch::factory()->open()->for($this->batch->store)->create();
    $cancelled = Order::factory()->for($live)->create(['subtotal' => 80000, 'fulfillment_status' => FulfillmentStatus::Cancelled]);
    $unpaid = Order::factory()->for($live)->create(['subtotal' => 70000]);
    OrderItem::factory()->for($cancelled)->create();
    OrderItem::factory()->for($unpaid)->create();

    $due = function (Batch $batch) {
        $path = $this->get(route('batches.export', [$batch, 'orders', 'xlsx']))->assertOk()->baseResponse->getFile()->getPathname();

        return SimpleExcelReader::create($path, 'xlsx')->getRows()->pluck('Due (Rp)')->all();
    };

    expect($due($live))->toBe([0, 70000])
        ->and($due($this->batch))->toBe([0]);
});
