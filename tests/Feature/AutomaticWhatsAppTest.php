<?php

use App\Enums\BatchStatus;
use App\Enums\DeliveryMethod;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Notifications\BatchAnnouncement;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\ItemsUnavailable;
use App\Notifications\OrderCancelled;
use App\Notifications\OrderReady;
use App\Notifications\OrderShipped;
use App\Notifications\PaymentConfirmed;
use App\Notifications\PaymentReminder;
use App\Notifications\RefundSent;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['services.fonnte.token' => 'made-up-token']);

    $this->accepted = ['status' => true, 'detail' => 'success! message in queue', 'id' => ['80367170'], 'process' => 'pending'];
    $this->batch = Batch::factory()->open()->for(Store::factory()->create(['name' => 'Titip Rara']))->create(['title' => 'PO Snack', 'pickup_location' => 'Stasiun Tebet, Sabtu.']);
    $this->seller = $this->batch->store->user;
    $this->order = fn (array $attributes = []) => Order::factory()->for($this->batch)->create([
        'code' => 'K7Q3MX', 'customer_name' => 'Siti', 'customer_whatsapp' => '6281234567890', 'customer_email' => null,
        'subtotal' => 200000, 'dp_amount' => 50000, 'locale' => 'en', ...$attributes,
    ]);
    $this->ready = ['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Processing];
    $this->link = fn (Order $order) => URL::signedRoute('orders.track', $order);
    $this->emails = fn () => app('mailer')->getSymfonyTransport()->messages();
    // What happens at the end of a request or command.
    $this->finish = fn () => app(DeferredCallbackCollection::class)->invoke();
    $this->sent = fn () => Http::recorded()->flatMap(fn (array $call) => json_decode($call[0]->data()[0]['contents'], true))->all();
});

test('nothing is sent without a token', function () {
    config(['services.fonnte.token' => '']);
    Http::fake();
    $order = ($this->order)($this->ready);
    $second = ($this->order)(['code' => 'EMAIL2', 'customer_email' => 'siti@mail.com', ...$this->ready]);

    $this->actingAs($this->seller)
        ->patch(route('batches.orders.status', $this->batch), ['orders' => [$order->id, $second->id], 'status' => 'ready'])
        ->assertSessionHas('status', '2 orders moved to Ready.');
    $this->post(route('batches.updates.store', $this->batch), ['message' => 'Barang sudah datang.'])
        ->assertSessionHas('status', 'News posted on the order pages and emailed to 1 buyer.');
    $this->get(route('batches.show', $this->batch))->assertSee('Also emailed to 1 buyer.')->assertDontSee(['buyer on WhatsApp', 'buyers on WhatsApp']);

    Http::assertNothingSent();
    expect(($this->emails)())->toHaveCount(2)
        ->and((new OrderReady)->via($order))->toBe([])
        ->and((new OrderReady)->via($second))->toBe(['mail']);
});

test('the gateway gets the token, the number, and the text the way it wants them', function () {
    Http::fake(['https://api.fonnte.com/send' => Http::response($this->accepted)]);
    Log::spy();
    $order = ($this->order)($this->ready);

    $this->actingAs($this->seller)->patch(route('orders.status', $order), ['status' => 'ready'])->assertSessionHasNoErrors();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->isMultipart()
        && $request->data()[0]['name'] === 'data'
        && $request->header('Authorization') === ['made-up-token']
        && json_decode($request->data()[0]['contents'], true) === [[
            'target' => '6281234567890',
            'message' => 'Hi Siti, your order K7Q3MX from Titip Rara is ready. It ships soon. Follow your order here: '.($this->link)($order),
            'delay' => '5-10',
            'preview' => false,
        ]]);
    Log::shouldNotHaveReceived('warning');
});

test('every event has its own text with the store, the order, and the link', function (Closure $notification, array $attributes, string $text) {
    Http::fake(['*' => Http::response($this->accepted)]);
    $order = ($this->order)($attributes);

    $order->notify($notification($order));
    ($this->finish)();

    expect(array_column(($this->sent)(), 'message'))->toBe([$text.' '.($this->link)($order)]);
})->with([
    'payment received' => [fn (Order $order) => new PaymentConfirmed(Payment::factory()->for($order)->create(), $order), ['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000], 'Hi Siti, Titip Rara received your payment for order K7Q3MX. Thank you! Follow your order here:'],
    'payment received, rest due' => [fn (Order $order) => new PaymentConfirmed(Payment::factory()->for($order)->create(), $order), ['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Ready], 'Hi Siti, Titip Rara received your payment for order K7Q3MX. Rp 150.000 is still due. Pay and send the proof here:'],
    'payment for a cancelled order' => [fn (Order $order) => new PaymentConfirmed(Payment::factory()->for($order)->create(), $order), ['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Cancelled], 'Hi Siti, Titip Rara received your payment for order K7Q3MX. This order was cancelled, so Titip Rara will send this money back to you. Your order page:'],
    'ready, rest due' => [fn () => new OrderReady, ['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Ready], 'Hi Siti, your order K7Q3MX from Titip Rara is ready. Rp 150.000 is still due. Pay and send the proof here:'],
    'ready for pickup' => [fn () => new OrderReady, ['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Ready, 'delivery_method' => DeliveryMethod::Pickup], 'Hi Siti, your order K7Q3MX from Titip Rara is ready. Pick it up: Stasiun Tebet, Sabtu. Your order page:'],
    'shipped' => [fn () => new OrderShipped, ['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000, 'fulfillment_status' => FulfillmentStatus::Shipped, 'tracking_number' => 'JNE123'], 'Hi Siti, your order K7Q3MX from Titip Rara is on its way. Tracking number: JNE123. Follow your order here:'],
    'reminder' => [fn () => new PaymentReminder, [], 'Hi Siti, your order K7Q3MX from Titip Rara is waiting for a payment of Rp 50.000. Pay and send the proof here:'],
    'items not available' => [fn () => new ItemsUnavailable('1 × Kit Kat'), [], 'Hi Siti, Titip Rara could not get part of your order K7Q3MX: 1 × Kit Kat. The new total of your order is Rp 200.000. Your order page:'],
    'items not available, money back' => [fn () => new ItemsUnavailable('1 × Kit Kat'), ['payment_status' => PaymentStatus::Paid, 'amount_paid' => 250000], 'Hi Siti, Titip Rara could not get part of your order K7Q3MX: 1 × Kit Kat. The new total of your order is Rp 200.000. You paid more than that, so Titip Rara sends the difference back to you. Your order page:'],
    'refund' => [fn (Order $order) => new RefundSent($order->refunds()->create(['amount' => 50000, 'proof_path' => 'refunds/a.jpg'])), [], 'Hi Siti, Titip Rara sent Rp 50.000 back to you for order K7Q3MX. See the transfer proof here:'],
    'cancelled, money back' => [fn () => new OrderCancelled, ['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Cancelled], 'Hi Siti, Titip Rara cancelled your order K7Q3MX. You paid Rp 50.000. Titip Rara sends it back to you, and the transfer proof will be on your order page. Your order page:'],
    'news' => [fn (Order $order) => new BatchAnnouncement($order->batch->updates()->create(['message' => "Barang sudah datang.\r\nDikirim minggu depan."]), WhatsAppChannel::class), [], "Hi Siti, Titip Rara posted news about your order K7Q3MX:\n\nBarang sudah datang.\nDikirim minggu depan.\n\nYour order page:"],
]);

test('money for a cancelled PO says the seller will send it back', function () {
    Http::fake(['*' => Http::response($this->accepted)]);
    $this->batch->forceFill(['status' => BatchStatus::Cancelled])->save();
    $order = ($this->order)();

    $order->refresh()->recordPayment(Payment::factory()->for($order)->create(['type' => PaymentType::Dp, 'amount' => 50000]));
    ($this->finish)();

    expect(($this->sent)())->toHaveCount(1)
        ->and(($this->sent)()[0]['message'])->toBe('Hi Siti, Titip Rara received your payment for order K7Q3MX. This PO was cancelled, so Titip Rara will send this money back to you. Your order page: '.($this->link)($order));
});

test('the text is in the language the buyer ordered in, not the seller\'s', function () {
    Http::fake(['*' => Http::response($this->accepted)]);
    $order = ($this->order)(['locale' => 'id', ...$this->ready]);
    $order->notify(new ItemsUnavailable('1 × Kit Kat'));
    $order->notify(new OrderReady);
    ($this->finish)();

    expect(array_column(($this->sent)(), 'message'))->toBe([
        'Halo Siti, sebagian pesananmu K7Q3MX tidak didapat Titip Rara: 1 × Kit Kat. Total baru pesananmu Rp 200.000. Halaman pesananmu: '.($this->link)($order),
        'Halo Siti, pesananmu K7Q3MX di Titip Rara sudah siap. Pesananmu segera dikirim. Pantau pesananmu di sini: '.($this->link)($order),
    ]);
});

test('a buyer with an email gets both, and a demo number that is too long gets nothing', function () {
    Http::fake(['*' => Http::response($this->accepted)]);

    ($this->order)(['customer_email' => 'siti@mail.com'])->notify(new OrderReady);
    ($this->order)(['code' => 'DEMO22', 'customer_whatsapp' => '628123456789012'])->notify(new OrderReady);
    ($this->finish)();

    expect(($this->emails)())->toHaveCount(1)
        ->and(array_column(($this->sent)(), 'target'))->toBe(['6281234567890']);
});

test('a gateway that fails is logged and changes nothing else', function (Closure $answer, string $reason) {
    Http::fake(['*' => $answer()]);
    Log::spy();
    Exceptions::fake();
    $order = ($this->order)(['customer_email' => 'siti@mail.com', ...$this->ready]);

    $this->actingAs($this->seller)->patch(route('orders.status', $order), ['status' => 'ready'])
        ->assertRedirect()->assertSessionHas('status', 'Order K7Q3MX is now ready.');

    expect($order->fresh()->fulfillment_status)->toBe(FulfillmentStatus::Ready)
        ->and(($this->emails)())->toHaveCount(1);
    Http::assertSentCount(1);
    Exceptions::assertNothingReported();
    // The exact context, so no phone number, text, link, or token can slip in.
    Log::shouldHaveReceived('warning')->once()->with('WhatsApp messages to buyers were not sent.', ['orders' => ['K7Q3MX'], 'reason' => $reason]);
})->with([
    'timeout' => [fn () => Http::failedConnection('cURL error 28: Operation timed out'), 'no answer'],
    'server error' => [fn () => Http::response('Bad gateway', 502), 'HTTP 502'],
    'refused with HTTP 200' => [fn () => Http::response(['reason' => 'insufficient quota', 'status' => false, 'requestid' => 2937124]), 'insufficient quota'],
    'refused token, written as Status' => [fn () => Http::response(['Status' => false, 'reason' => 'token invalid', 'requestid' => 2937124]), 'token invalid'],
    'a page instead of an answer' => [fn () => Http::response('<html>Maintenance</html>'), 'HTTP 200'],
    'a reason that names the number' => [fn () => Http::response(['status' => false, 'reason' => 'target 6281234567890 invalid']), 'target ... invalid'],
]);

test('a mail server that refuses an email does not stop the WhatsApp message', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    Exceptions::fake();
    Http::fake(['*' => Http::response($this->accepted)]);
    $order = ($this->order)(['customer_email' => 'siti@mail.com', ...$this->ready]);

    $this->actingAs($this->seller)->patch(route('orders.status', $order), ['status' => 'ready'])->assertSessionHasNoErrors();

    Exceptions::assertReportedCount(1);
    expect(($this->sent)())->toHaveCount(1);
});

test('a change that rolls back sends nothing', function () {
    Http::fake(['*' => Http::response($this->accepted)]);
    $order = ($this->order)($this->ready);

    try {
        DB::transaction(function () use ($order) {
            $order->updateFulfillmentStatus(FulfillmentStatus::Ready);

            throw new RuntimeException('Something later in the request failed.');
        });
    } catch (RuntimeException) {
    }
    ($this->finish)();

    Http::assertNothingSent();
});

test('a saved change still sends its message when the page ends in an error', function () {
    Http::fake(['*' => Http::response($this->accepted)]);
    $order = ($this->order)($this->ready);
    Route::get('/test-error', function () use ($order) {
        $order->updateFulfillmentStatus(FulfillmentStatus::Ready);
        abort(503);
    });

    $this->get('/test-error')->assertServiceUnavailable();

    expect(($this->sent)())->toHaveCount(1);
});

test('a bulk move makes one call after the page is done', function () {
    Http::fake(['*' => Http::response($this->accepted)]);
    $orders = Order::factory()->paid()->count(3)->for($this->batch)->create(['customer_email' => null, 'fulfillment_status' => FulfillmentStatus::Processing]);

    $orders->each->updateFulfillmentStatus(FulfillmentStatus::Ready);
    Http::assertNothingSent();
    ($this->finish)();
    Http::assertSentCount(1);
    expect(array_column(($this->sent)(), 'target'))->toBe($orders->pluck('customer_whatsapp')->all());

    $this->actingAs($this->seller)
        ->patch(route('batches.orders.status', $this->batch), ['orders' => $orders->pluck('id')->all(), 'status' => 'shipped'])
        ->assertSessionHas('status', '3 orders moved to Shipped.');
    Http::assertSentCount(2);
    expect(($this->sent)())->toHaveCount(6);
});

test('with a queue worker only the emails wait for it', function () {
    config(['queue.default' => 'database']);
    Http::fake(['*' => Http::response($this->accepted)]);
    $orders = Order::factory()->paid()->count(2)->for($this->batch)->create(['fulfillment_status' => FulfillmentStatus::Processing]);

    $this->actingAs($this->seller)
        ->patch(route('batches.orders.status', $this->batch), ['orders' => $orders->pluck('id')->all(), 'status' => 'ready'])
        ->assertSessionHas('status', '2 orders moved to Ready.');

    Http::assertSentCount(1);
    expect(($this->sent)())->toHaveCount(2)
        ->and(($this->emails)())->toHaveCount(0)
        ->and(DB::table('jobs')->count())->toBe(2);
});

test('news goes once to every number and once to every address', function () {
    Http::fake(['*' => Http::response($this->accepted)]);
    // The newest order of this buyer has no email, but the older one does.
    ($this->order)(['customer_email' => 'siti@mail.com']);
    $newest = ($this->order)(['code' => 'NEWEST']);
    ($this->order)(['code' => 'RUDI22', 'customer_whatsapp' => '6281111111111', 'customer_email' => 'siti@mail.com']);
    ($this->order)(['code' => 'GONE22', 'customer_whatsapp' => '6282222222222', 'fulfillment_status' => FulfillmentStatus::Cancelled]);
    ($this->order)(['code' => 'DEMO22', 'customer_whatsapp' => '628123456789012']);

    $this->actingAs($this->seller)->get(route('batches.show', $this->batch))->assertSeeInOrder(['Also sent to 2 buyers on WhatsApp.', 'Also emailed to 1 buyer.']);
    $this->post(route('batches.updates.store', $this->batch), ['message' => 'Barang sudah datang.'])
        ->assertSessionHas('status', 'News posted on the order pages and emailed to 1 buyer. It goes to 2 buyers on WhatsApp.');

    Http::assertSentCount(1);
    expect(($this->emails)())->toHaveCount(1)
        ->and(array_column(($this->sent)(), 'target'))->toBe(['6281111111111', '6281234567890'])
        ->and(($this->sent)()[1]['message'])->toContain('NEWEST')->toEndWith(($this->link)($newest));
});

test('the news form does not say that nobody gave an email when WhatsApp reaches them', function () {
    ($this->order)();

    $this->actingAs($this->seller)->get(route('batches.show', $this->batch))->assertSee('Also sent to 1 buyer on WhatsApp.')->assertDontSee('No buyer gave an email address.');
});

test('cancelling a PO tells every buyer who is still waiting, in one call', function () {
    Http::fake(['*' => Http::response($this->accepted)]);
    ($this->order)();
    ($this->order)(['code' => 'SECOND', 'customer_whatsapp' => '6281234567891']);
    ($this->order)(['code' => 'GOTIT', 'fulfillment_status' => FulfillmentStatus::Shipped, ...['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000]]);

    $this->actingAs($this->seller)->get(route('batches.show', $this->batch))->assertSee('Buyers who are still waiting are told on WhatsApp, and by email if they gave an address.');
    $this->patch(route('batches.status', $this->batch), ['status' => 'cancelled'])->assertSessionHasNoErrors();
    ($this->finish)();

    Http::assertSentCount(1);
    expect(array_column(($this->sent)(), 'target'))->toBe(['6281234567890', '6281234567891'])
        ->and(($this->sent)()[0]['message'])->toStartWith('Hi Siti, Titip Rara cancelled PO Snack, so your order K7Q3MX stops too. You have not paid anything');
});

test('payment reminders reach buyers without an email only when WhatsApp is on', function (string $token, int $messages) {
    config(['services.fonnte.token' => $token]);
    Http::fake(['*' => Http::response($this->accepted)]);
    $this->travelTo(now()->subDay(), fn () => ($this->order)());

    $this->artisan('orders:send-reminders')->assertSuccessful();
    ($this->finish)();

    expect(($this->sent)())->toHaveCount($messages);
})->with(['on' => ['made-up-token', 1], 'off' => ['', 0]]);

test('the checkout says that updates come on WhatsApp only when they do', function () {
    $product = Product::factory()->for($this->batch)->create();
    $page = fn () => $this->withSession(["carts.{$this->batch->id}" => [['product_id' => $product->id, 'variant_id' => null, 'qty' => 1]]])
        ->get(route('checkout.create', $this->batch))->assertOk()->assertSee('The seller contacts you here about your order.');

    $page()->assertSee('You also get order updates on WhatsApp.');

    config(['services.fonnte.token' => null]);
    $page()->assertDontSee('You also get order updates on WhatsApp.');
});
