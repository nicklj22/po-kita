<?php

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

const SNAP_URL = 'https://app.sandbox.midtrans.com/snap/v1/transactions';
const SERVER_KEY = 'SB-Mid-server-test';

beforeEach(function () {
    config(['services.midtrans.server_key' => SERVER_KEY, 'services.midtrans.client_key' => 'SB-Mid-client-test']);

    $this->order = Order::factory()->create(['code' => 'K7Q3MX', 'subtotal' => 200000, 'dp_amount' => 50000]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function midtransStatus(Payment $payment, array $overrides = []): array
{
    return [
        'status_code' => '200',
        'order_id' => $payment->gateway_order_id,
        'gross_amount' => number_format($payment->amount, 2, '.', ''),
        'transaction_status' => 'settlement',
        'fraud_status' => 'accept',
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $status
 */
function fakeMidtransStatus(array $status): void
{
    Http::fake(['https://api.sandbox.midtrans.com/v2/*/status' => Http::response($status)]);
}

/**
 * @param  array<string, mixed>  $body
 */
function sendNotification(array $body, string $serverKey = SERVER_KEY): TestResponse
{
    $body['signature_key'] ??= hash('sha512', $body['order_id'].$body['status_code'].$body['gross_amount'].$serverKey);

    return test()->post(route('payments.midtrans.notification'), $body);
}

function midtransPayment(Order $order): Payment
{
    return Payment::factory()->midtrans()->for($order)->create(['type' => PaymentType::Dp, 'amount' => 50000]);
}

test('the Midtrans button is hidden without keys', function () {
    config(['services.midtrans.server_key' => null]);

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertOk()
        ->assertSee('Pay by transfer')
        ->assertDontSee('with Midtrans');

    $this->post(URL::signedRoute('orders.payments.midtrans', $this->order))->assertNotFound();
});

test('paying with Midtrans asks Snap for a token with the amount from the database', function () {
    Http::fake([
        SNAP_URL => Http::response(['token' => 'snap-token-1', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-1'], 201),
        'https://api.sandbox.midtrans.com/*' => Http::response(['status_code' => '404'], 404),
    ]);

    $this->get(URL::signedRoute('orders.track', $this->order))->assertSee('Pay Rp 50.000 with Midtrans');

    $this->followingRedirects()
        ->post(URL::signedRoute('orders.payments.midtrans', $this->order), ['amount' => 1])
        ->assertOk()
        ->assertSee('https://app.sandbox.midtrans.com/snap/snap.js', false)
        ->assertSee('data-client-key="SB-Mid-client-test"', false)
        ->assertSee('snap-token-1')
        ->assertDontSee(SERVER_KEY);

    expect(Payment::sole())
        ->type->toBe(PaymentType::Dp)
        ->method->toBe(PaymentChannel::Midtrans)
        ->amount->toBe(50000)
        ->gateway_order_id->toBe('POK-K7Q3MX-DP-1')
        ->snap_token->toBe('snap-token-1');

    Http::assertSent(fn (Request $request) => $request->url() === SNAP_URL
        && $request->hasHeader('Authorization', 'Basic '.base64_encode(SERVER_KEY.':'))
        && $request['transaction_details'] === ['order_id' => 'POK-K7Q3MX-DP-1', 'gross_amount' => 50000]
        && $request['item_details'] === [['id' => 'dp', 'price' => 50000, 'quantity' => 1, 'name' => 'Down payment for order K7Q3MX']]
        && str_starts_with($request['callbacks']['finish'], route('orders.track', $this->order).'?')
        && str_contains($request['callbacks']['finish'], 'signature='));
});

test('paying again reuses the Snap token', function () {
    Http::fake([SNAP_URL => Http::response(['token' => 'snap-token-1'], 201)]);

    $this->post(URL::signedRoute('orders.payments.midtrans', $this->order))->assertSessionHas('snap_token', 'snap-token-1');
    $this->post(URL::signedRoute('orders.payments.midtrans', $this->order))->assertSessionHas('snap_token', 'snap-token-1');

    Http::assertSentCount(1);
    expect(Payment::count())->toBe(1);
});

test('a failed Snap request fails the attempt, and the retry gets a new order id', function () {
    Http::fakeSequence(SNAP_URL)
        ->push(['error_messages' => ['Access denied']], 401)
        ->push(['token' => 'snap-token-2'], 201);

    $this->post(URL::signedRoute('orders.payments.midtrans', $this->order))
        ->assertSessionHasErrors(['payment' => 'Midtrans did not respond. Try again in a minute, or pay by transfer.']);

    expect(Payment::sole()->status)->toBe(PaymentAttemptStatus::Failed);

    $this->post(URL::signedRoute('orders.payments.midtrans', $this->order))->assertSessionHas('snap_token', 'snap-token-2');

    expect(Payment::latest('id')->first()->gateway_order_id)->toBe('POK-K7Q3MX-DP-2');
});

test('a notification with a wrong signature is rejected', function () {
    Http::fake();
    $payment = midtransPayment($this->order);

    sendNotification([...midtransStatus($payment), 'signature_key' => str_repeat('a', 128)])->assertForbidden();

    config(['services.midtrans.server_key' => '']);
    sendNotification(midtransStatus($payment), serverKey: '')->assertForbidden();

    Http::assertNothingSent();
    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending);
});

test('a valid notification marks the payment paid exactly once, even when sent twice', function () {
    $payment = midtransPayment($this->order);
    fakeMidtransStatus(midtransStatus($payment));

    sendNotification(midtransStatus($payment))->assertOk();
    sendNotification(midtransStatus($payment))->assertOk();

    expect($payment->fresh())
        ->status->toBe(PaymentAttemptStatus::Paid)
        ->gateway_payload->transaction_status->toBe('settlement')
        ->and($this->order->fresh())
        ->payment_status->toBe(PaymentStatus::DpPaid)
        ->amount_paid->toBe(50000);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.sandbox.midtrans.com/v2/'.$payment->gateway_order_id.'/status'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode(SERVER_KEY.':')));
});

test('a payment is not marked paid when the Midtrans amount differs', function () {
    $payment = midtransPayment($this->order);
    fakeMidtransStatus(midtransStatus($payment, ['gross_amount' => '5000.00']));

    sendNotification(midtransStatus($payment))->assertOk();

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($this->order->fresh())
        ->payment_status->toBe(PaymentStatus::Unpaid)
        ->amount_paid->toBe(0);
});

test('the status from Midtrans decides the outcome, not the notification', function (array $status, PaymentAttemptStatus $expected) {
    $payment = midtransPayment($this->order);
    fakeMidtransStatus(midtransStatus($payment, $status));

    sendNotification(midtransStatus($payment))->assertOk();

    expect($payment->fresh()->status)->toBe($expected);
})->with([
    'settlement' => [['transaction_status' => 'settlement'], PaymentAttemptStatus::Paid],
    'card capture accepted' => [['transaction_status' => 'capture', 'fraud_status' => 'accept'], PaymentAttemptStatus::Paid],
    'card capture challenged' => [['transaction_status' => 'capture', 'fraud_status' => 'challenge'], PaymentAttemptStatus::Pending],
    'pending' => [['transaction_status' => 'pending'], PaymentAttemptStatus::Pending],
    'deny' => [['transaction_status' => 'deny'], PaymentAttemptStatus::Failed],
    'cancel' => [['transaction_status' => 'cancel'], PaymentAttemptStatus::Failed],
    'expire' => [['transaction_status' => 'expire'], PaymentAttemptStatus::Failed],
    'failure' => [['transaction_status' => 'failure'], PaymentAttemptStatus::Failed],
]);

test('a failed attempt stays failed when a late settlement arrives', function () {
    $payment = midtransPayment($this->order);
    $payment->applyGatewayStatus(midtransStatus($payment, ['transaction_status' => 'expire']));

    $payment->applyGatewayStatus(midtransStatus($payment));

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($this->order->fresh()->amount_paid)->toBe(0);
});

test('a paid attempt stays paid when a late expiry arrives', function () {
    $payment = midtransPayment($this->order);
    $payment->applyGatewayStatus(midtransStatus($payment));

    $payment->applyGatewayStatus(midtransStatus($payment, ['transaction_status' => 'expire']));

    expect($payment->fresh())
        ->status->toBe(PaymentAttemptStatus::Paid)
        ->gateway_payload->transaction_status->toBe('settlement');
});

test('opening the tracking page confirms a settled Midtrans payment', function () {
    $payment = midtransPayment($this->order);
    fakeMidtransStatus(midtransStatus($payment));

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertOk()
        ->assertSee('Down payment paid');

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid);
});

test('the tracking page still opens when Midtrans is down', function () {
    $payment = midtransPayment($this->order);
    Http::fake(['https://api.sandbox.midtrans.com/*' => Http::failedConnection()]);

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertOk()
        ->assertSee('Pay the Rp 50.000 down payment to confirm your order.');

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending);
});

test('the page waits at most 5 seconds for Midtrans, and skips an attempt whose check failed for a minute', function () {
    midtransPayment($this->order);
    $timeouts = [];
    Http::fake(function (Request $request, array $options) use (&$timeouts) {
        $timeouts[] = $options['timeout'];

        return Http::failedConnection();
    });

    $this->get(URL::signedRoute('orders.track', $this->order))->assertOk();
    $this->get(URL::signedRoute('orders.track', $this->order))->assertOk();

    expect($timeouts)->toBe([5]);

    $this->travel(61)->seconds();
    $this->get(URL::signedRoute('orders.track', $this->order))->assertOk();

    expect($timeouts)->toBe([5, 5]);
});

test('a Midtrans payment in progress is mentioned above the transfer details', function () {
    PaymentMethod::factory()->for($this->order->batch->store)->create(['account_number' => '1234567890']);
    $payment = midtransPayment($this->order);
    $notice = 'Tap the Midtrans button to see its payment details again. Pay by transfer only if that payment expires, or you pay twice.';
    // Before the buyer chooses a method on the Snap page, Midtrans has no transaction for the order id.
    Http::fake(['https://api.sandbox.midtrans.com/v2/*/status' => Http::sequence()
        ->push(['status_code' => '404'], 404)
        ->push(midtransStatus($payment, ['transaction_status' => 'pending', 'payment_type' => 'bank_transfer']))
        ->whenEmpty(Http::response(midtransStatus($payment, ['transaction_status' => 'pending', 'payment_type' => 'bank_transfer'])))]);

    $this->get(URL::signedRoute('orders.track', $this->order))->assertDontSee($notice);

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertSeeInOrder(['Or pay by transfer', 'You started a Midtrans payment', $notice, 'Send exactly Rp 50.000', '1234567890']);

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending);

    // The down payment arrived by transfer, so that virtual account no longer pays the part that is due.
    $this->order->forceFill(['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Ready])->save();

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertSee('Send exactly Rp 150.000')
        ->assertDontSee($notice);
});

test('the Snap finish redirect keeps the tracking link valid', function () {
    $this->get(URL::signedRoute('orders.track', $this->order).'&order_id=POK-K7Q3MX-DP-1&status_code=200&transaction_status=settlement')
        ->assertOk();
});

test('while the seller is suspended, no Midtrans payment starts, but one already started is still recorded', function () {
    $started = midtransPayment($this->order);
    $other = Order::factory()->for($this->order->batch)->create();
    $this->order->batch->store->user->forceFill(['suspended_at' => now()])->save();

    Http::fake([
        SNAP_URL => Http::response(['token' => 'snap-token-1'], 201),
        'https://api.sandbox.midtrans.com/v2/*/status' => Http::response(midtransStatus($started)),
    ]);

    $this->get(URL::signedRoute('orders.track', $other))
        ->assertSee('This store is not taking payments right now.')
        ->assertDontSee('with Midtrans');

    $this->post(URL::signedRoute('orders.payments.midtrans', $other))
        ->assertSessionHasErrors(['payment' => 'This store is not taking payments right now.']);

    sendNotification(midtransStatus($started))->assertOk();

    Http::assertNotSent(fn (Request $request) => $request->url() === SNAP_URL);
    expect($other->payments()->count())->toBe(0)
        ->and($started->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($this->order->fresh()->payment_status)->toBe(PaymentStatus::DpPaid);
});

test('a Midtrans payment started after the session expired goes back to the tracking page with a message', function () {
    Http::fake();
    // Outside tests, a form without its session's token is refused before it reaches the controller.
    app()['env'] = 'local';
    $tracking = URL::signedRoute('orders.track', $this->order);

    $this->from($tracking)
        ->post(URL::signedRoute('orders.payments.midtrans', $this->order))
        ->assertRedirect($tracking)
        ->assertSessionHasErrors(['payment' => 'This page was open too long. Tap the Midtrans button again.']);

    Http::assertNothingSent();
    expect($this->order->payments()->count())->toBe(0);
});
