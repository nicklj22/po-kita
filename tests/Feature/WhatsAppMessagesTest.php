<?php

use App\Enums\BatchStatus;
use App\Enums\DeliveryMethod;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\WhatsAppMessage;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Store;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->batch = Batch::factory()->open()->for(Store::factory()->create(['name' => 'Titip Rara']))->create(['pickup_location' => 'Stasiun Tebet, Sabtu.']);
    $this->order = fn (array $attributes = []) => Order::factory()->for($this->batch)->create([
        'code' => 'K7Q3MX', 'customer_name' => 'Siti', 'customer_whatsapp' => '6281234567890', 'subtotal' => 200000, 'dp_amount' => 50000, 'locale' => 'en', ...$attributes,
    ]);
    $this->link = fn (Order $order) => URL::signedRoute('orders.track', $order);
});

test('the message fits the step of the order', function (array $attributes, string $text) {
    $order = ($this->order)($attributes);
    [$message] = WhatsAppMessage::forOrder($order);

    expect($message->textFor($order))->toBe($text.' '.($this->link)($order));
})->with([
    'down payment due' => [[], 'Hi Siti, your order K7Q3MX from Titip Rara is waiting for a payment of Rp 50.000. Pay and send the proof here:'],
    'paid' => [['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000], 'Hi Siti, Titip Rara received your payment for order K7Q3MX. Thank you! Follow your order here:'],
    'ready, rest due' => [['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Ready], 'Hi Siti, your order K7Q3MX from Titip Rara is ready. Rp 150.000 is still due. Pay and send the proof here:'],
    'ready to ship' => [['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Ready], 'Hi Siti, your order K7Q3MX from Titip Rara is ready. It ships soon. Follow your order here:'],
    'ready for pickup' => [['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Ready, 'delivery_method' => DeliveryMethod::Pickup], 'Hi Siti, your order K7Q3MX from Titip Rara is ready. Pick it up: Stasiun Tebet, Sabtu. Your order page:'],
    'shipped' => [['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Shipped, 'tracking_number' => 'JNE123'], 'Hi Siti, your order K7Q3MX from Titip Rara is on its way. Tracking number: JNE123. Follow your order here:'],
    'shipped without a number' => [['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Shipped], 'Hi Siti, your order K7Q3MX from Titip Rara is on its way. Follow your order here:'],
    'cancelled, money to send back' => [['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Cancelled], 'Hi Siti, your order K7Q3MX from Titip Rara was cancelled. We send your Rp 50.000 back. Reply with your bank or e-wallet account number. Your order page:'],
    'cancelled and refunded' => [['payment_status' => PaymentStatus::Refunded, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Cancelled], 'Hi Siti, your order K7Q3MX from Titip Rara was cancelled. Your Rp 50.000 was sent back. Your order page:'],
    'cancelled, nothing paid' => [['fulfillment_status' => FulfillmentStatus::Cancelled], 'Hi Siti, your order K7Q3MX from Titip Rara was cancelled. Your order page:'],
]);

test('only the order link is left when there is nothing to say about the step', function () {
    $proofSent = ($this->order)();
    Payment::factory()->for($proofSent)->create();
    $expired = ($this->order)(['code' => 'EXPR22', 'payment_status' => PaymentStatus::Expired]);
    $completed = ($this->order)(['code' => 'DONE22', 'payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Completed]);

    expect(array_map(WhatsAppMessage::forOrder(...), [$proofSent, $expired, $completed]))->each->toBe([WhatsAppMessage::OrderLink]);

    $this->batch->forceFill(['status' => BatchStatus::Cancelled])->save();
    $paid = ($this->order)(['code' => 'POGONE', 'payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Ready]);
    expect(WhatsAppMessage::forOrder($paid->refresh()))->toBe([WhatsAppMessage::OrderLink]);
});

test('a ready order asks for no money while the buyer\'s proof waits', function () {
    $order = ($this->order)(['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Ready]);
    $order->startPayment('proofs/siti.jpg');

    expect(WhatsAppMessage::Ready->textFor($order))->toBe('Hi Siti, your order K7Q3MX from Titip Rara is ready. Follow your order here: '.($this->link)($order));

    $order->forceFill(['delivery_method' => DeliveryMethod::Pickup])->save();
    expect(WhatsAppMessage::Ready->textFor($order))->toContain('is ready. Pick it up: Stasiun Tebet, Sabtu. Your order page:');
});

test('the seller\'s order page opens WhatsApp with the message in the buyer\'s language', function () {
    $order = ($this->order)(['locale' => 'id']);

    $this->actingAs($this->batch->store->user)->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee(['Message the buyer', 'Ask for the payment', 'Order link'])
        ->assertSee('https://wa.me/6281234567890?text='.rawurlencode('Halo Siti, pesananmu K7Q3MX di Titip Rara menunggu pembayaran Rp 50.000. Bayar dan kirim buktinya di sini: '.($this->link)($order)))
        ->assertSee('https://wa.me/6281234567890?text='.rawurlencode('Halo Siti, ini halaman pesananmu K7Q3MX di Titip Rara: '.($this->link)($order)));
});
