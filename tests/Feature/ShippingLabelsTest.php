<?php

use App\Enums\BatchStatus;
use App\Enums\DeliveryMethod;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use Illuminate\Support\Facades\View;

beforeEach(function () {
    $this->batch = Batch::factory()->for(Store::factory()->create(['name' => 'Titip Rara']))->create(['slug' => 'po-snack', 'title' => 'PO Snack']);
    $this->actingAs($this->batch->store->user);
    $this->labels = fn (array $filters = []) => $this->from(route('batches.orders.index', $this->batch))
        ->get(route('batches.export', ['batch' => $this->batch, 'report' => 'labels', 'format' => 'pdf'] + $filters));

    // The orders that reach the label page, by code.
    $this->printed = null;
    View::composer('exports.labels', function ($view) {
        $this->printed = $view->getData()['orders']->pluck('code')->all();
    });
});

test('paid orders that are not sent yet get a label', function () {
    foreach ([
        ['PAID22', PaymentStatus::Paid, FulfillmentStatus::Pending],
        ['DPDP22', PaymentStatus::DpPaid, FulfillmentStatus::Processing],
        ['READY2', PaymentStatus::Paid, FulfillmentStatus::Ready],
        ['UNPAID', PaymentStatus::Unpaid, FulfillmentStatus::Pending],
        ['SENT22', PaymentStatus::Paid, FulfillmentStatus::Shipped],
        ['BATAL2', PaymentStatus::Paid, FulfillmentStatus::Cancelled],
    ] as [$code, $payment, $fulfillment]) {
        Order::factory()->for($this->batch)->create(['code' => $code, 'payment_status' => $payment, 'fulfillment_status' => $fulfillment]);
    }

    $pdf = ($this->labels)()->assertOk()->assertDownload('po-snack-labels-'.now()->format('Y-m-d').'.pdf');
    expect($pdf->getContent())->toStartWith('%PDF-')
        ->and($this->printed)->toBe(['PAID22', 'DPDP22', 'READY2']);

    ($this->labels)(['fulfillment' => 'shipped'])->assertOk();
    expect($this->printed)->toBe(['SENT22']);

    ($this->labels)(['search' => 'ready2'])->assertOk();
    expect($this->printed)->toBe(['READY2']);

    ($this->labels)(['fulfillment' => 'cancelled'])->assertRedirect(route('batches.orders.index', $this->batch))->assertSessionHasErrors('export');
});

test('a cancelled PO has no labels to send, only those of orders already sent', function () {
    Order::factory()->for($this->batch)->paid()->create(['code' => 'WAIT22']);
    Order::factory()->for($this->batch)->paid()->create(['code' => 'SENT22', 'fulfillment_status' => FulfillmentStatus::Shipped]);
    $this->batch->forceFill(['status' => BatchStatus::Cancelled])->save();

    ($this->labels)()->assertSessionHasErrors('export');
    ($this->labels)(['fulfillment' => 'pending'])->assertSessionHasErrors('export');
    ($this->labels)(['fulfillment' => 'shipped'])->assertOk();
    expect($this->printed)->toBe(['SENT22']);
});

test('a long name without spaces breaks inside its own label and column', function () {
    $orders = Order::factory()->for($this->batch)->count(1)->create(['customer_name' => str_repeat('W', 100)]);
    $page = ['batch' => $this->batch, 'orders' => $orders->load('items')];

    expect((string) $this->view('exports.labels', $page))->toMatch('/\.sheet td \{[^}]*overflow-wrap: anywhere/')
        ->and((string) $this->view('exports.orders', $page))->toContain('.wrap { overflow-wrap: anywhere; }', '<td class="wrap">'.str_repeat('W', 100));
});

test('a label shows who gets what', function () {
    $order = Order::factory()->for($this->batch)->paid()->create(['code' => 'K7Q3MX', 'customer_name' => 'Siti <Aminah>', 'customer_whatsapp' => '628123', 'shipping_address' => "Jl. Mawar No. 5\nBandung"]);
    OrderItem::factory()->for($order)->create(['item_name' => 'Kit Kat (Matcha)', 'qty' => 3]);
    $pickup = Order::factory()->for($this->batch)->paid()->create(['delivery_method' => DeliveryMethod::Pickup, 'shipping_address' => null]);

    $this->view('exports.labels', ['batch' => $this->batch, 'orders' => $this->batch->orders()->with('items')->get()])
        ->assertSeeInOrder(['K7Q3MX', 'From Titip Rara', 'PO Snack', 'Siti <Aminah>', '+628123', 'Jl. Mawar No. 5', 'Bandung', '3 × Kit Kat (Matcha)', $pickup->code, 'Picked up by the buyer']);
});

test('the orders page links to the labels with its filters', function () {
    Order::factory()->for($this->batch)->paid()->create();

    $this->get(route('batches.orders.index', ['batch' => $this->batch, 'payment' => 'paid']))
        ->assertOk()
        ->assertSee(route('batches.export', ['batch' => $this->batch, 'report' => 'labels', 'format' => 'pdf', 'payment' => 'paid']));
});

test('labels are a PDF for the batch\'s own seller only', function () {
    $this->get("/batches/{$this->batch->id}/export/labels.xlsx")->assertNotFound();
    $this->actingAs(Store::factory()->create()->user);
    ($this->labels)()->assertForbidden();
});
