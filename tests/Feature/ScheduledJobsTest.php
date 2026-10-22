<?php

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Notifications\BatchClosed;
use App\Notifications\PaymentConfirmed;
use App\Notifications\PaymentReminder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    Notification::fake();
});

function soldOutProduct(Batch $batch, int $quota, array $order = []): Product
{
    $product = Product::factory()->for($batch)->create(['quota' => $quota]);
    OrderItem::factory()->for(Order::factory()->for($batch)->create($order))->for($product)->create(['qty' => $quota]);

    return $product;
}

function pendingMidtransPayment(string $gatewayOrderId, array $attributes = []): Payment
{
    $order = Order::factory()->create(['subtotal' => 200000, 'dp_amount' => 50000]);

    return Payment::factory()->midtrans()->for($order)->create([
        'type' => PaymentType::Dp,
        'amount' => 50000,
        'gateway_order_id' => $gatewayOrderId,
        ...$attributes,
    ]);
}

/**
 * @return array<string, mixed>
 */
function gatewayStatus(string $gatewayOrderId, string $transactionStatus): array
{
    return [
        'status_code' => '200',
        'order_id' => $gatewayOrderId,
        'gross_amount' => '50000.00',
        'transaction_status' => $transactionStatus,
        'fraud_status' => 'accept',
    ];
}

function statusUrl(string $gatewayOrderId): string
{
    return "https://api.sandbox.midtrans.com/v2/{$gatewayOrderId}/status";
}

test('the jobs run hourly, and reminders daily at 09:00 WIB', function () {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event) => [Str::afterLast((string) $event->command, ' ') => $event->expression]);

    expect($events->all())->toBe([
        'batches:close' => '0 * * * *',
        'payments:sync-midtrans' => '0 * * * *',
        'orders:send-reminders' => '0 9 * * *',
    ])->and(config('app.timezone'))->toBe('Asia/Jakarta');
});

test('closing time passed: the batch closes and the seller is told', function () {
    $due = Batch::factory()->open()->create(['title' => 'PO Snack Jepang', 'closes_at' => now()->subMinute()]);
    $later = Batch::factory()->open()->create(['closes_at' => now()->addHour()]);
    $draft = Batch::factory()->create(['closes_at' => now()->subMinute()]);

    $this->artisan('batches:close')->expectsOutputToContain('Closed 1 batch.')->assertSuccessful();

    expect($due->fresh()->status)->toBe(BatchStatus::Closed)
        ->and($later->fresh()->status)->toBe(BatchStatus::Open)
        ->and($draft->fresh()->status)->toBe(BatchStatus::Draft);

    Notification::assertSentTo($due->store->user, BatchClosed::class, function (BatchClosed $notification) use ($due) {
        expect($notification->toArray($due->store->user))->toBe([
            'title' => 'PO Snack Jepang closed',
            'body' => 'Its closing time passed. The recap lists what to buy or make.',
            'url' => "/batches/{$due->id}/recap",
        ]);

        return $notification->batch->is($due);
    });
    Notification::assertCount(1);

    $this->artisan('batches:close')->expectsOutputToContain('No batches to close.');
    Notification::assertCount(1);
});

test('a batch closes early once orders with money received fill every quota', function () {
    $soldOut = Batch::factory()->open()->create();
    soldOutProduct($soldOut, 2, ['payment_status' => PaymentStatus::DpPaid]);
    soldOutProduct($soldOut, 1, ['payment_status' => PaymentStatus::Paid]);

    // Unpaid orders hold the quota, but the seller may cancel them, and a closed batch cannot reopen.
    $unpaid = Batch::factory()->open()->create();
    soldOutProduct($unpaid, 2);
    soldOutProduct($unpaid, 1, ['payment_status' => PaymentStatus::Paid]);

    $unlimited = Batch::factory()->open()->create();
    soldOutProduct($unlimited, 2, ['payment_status' => PaymentStatus::Paid]);
    Product::factory()->for($unlimited)->create(['quota' => null]);

    $released = Batch::factory()->open()->create();
    soldOutProduct($released, 2, ['payment_status' => PaymentStatus::Paid, 'fulfillment_status' => FulfillmentStatus::Cancelled]);

    $empty = Batch::factory()->open()->create();

    $this->artisan('batches:close')->expectsOutputToContain('Closed 1 batch.');

    expect($soldOut->fresh()->status)->toBe(BatchStatus::Closed)
        ->and($unpaid->fresh()->status)->toBe(BatchStatus::Open)
        ->and($unlimited->fresh()->status)->toBe(BatchStatus::Open)
        ->and($released->fresh()->status)->toBe(BatchStatus::Open)
        ->and($empty->fresh()->status)->toBe(BatchStatus::Open);

    Notification::assertSentTo($soldOut->store->user, BatchClosed::class, function (BatchClosed $notification) use ($soldOut) {
        expect($notification->toArray($soldOut->store->user)['body'])
            ->toBe('Every product sold out, so it closed before its closing time. The recap lists what to buy or make.');

        return $notification->soldOut;
    });
});

test('pending Midtrans payments are settled or failed from the Get Status API', function () {
    config(['services.midtrans.server_key' => 'SB-Mid-server-test', 'services.midtrans.client_key' => 'SB-Mid-client-test']);

    $settled = pendingMidtransPayment('POK-AAAAAA-DP-1');
    $expired = pendingMidtransPayment('POK-BBBBBB-DP-1');
    $waiting = pendingMidtransPayment('POK-CCCCCC-DP-1');
    $paid = pendingMidtransPayment('POK-DDDDDD-DP-1', ['status' => PaymentAttemptStatus::Paid]);
    $proof = Payment::factory()->create();

    Http::fake([
        statusUrl('POK-AAAAAA-DP-1') => Http::response(gatewayStatus('POK-AAAAAA-DP-1', 'settlement')),
        statusUrl('POK-BBBBBB-DP-1') => Http::response(gatewayStatus('POK-BBBBBB-DP-1', 'expire')),
        statusUrl('POK-CCCCCC-DP-1') => Http::response(gatewayStatus('POK-CCCCCC-DP-1', 'pending')),
    ]);

    $this->artisan('payments:sync-midtrans')->expectsOutputToContain('Checked 3 pending Midtrans payments.')->assertSuccessful();

    expect($settled->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($settled->order->fresh()->payment_status)->toBe(PaymentStatus::DpPaid)
        ->and($expired->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($waiting->fresh()->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($paid->fresh()->status)->toBe(PaymentAttemptStatus::Paid)
        ->and($proof->fresh()->status)->toBe(PaymentAttemptStatus::Pending);

    Http::assertSentCount(3);
    Notification::assertSentTo($settled->order, PaymentConfirmed::class);
});

test('an attempt Midtrans never heard of fails after a day', function () {
    config(['services.midtrans.server_key' => 'SB-Mid-server-test', 'services.midtrans.client_key' => 'SB-Mid-client-test']);

    $abandoned = pendingMidtransPayment('POK-AAAAAA-DP-1', ['created_at' => now()->subHours(25)]);
    $recent = pendingMidtransPayment('POK-BBBBBB-DP-1', ['created_at' => now()->subHours(23)]);

    Http::fake(['https://api.sandbox.midtrans.com/v2/*/status' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."])]);

    $this->artisan('payments:sync-midtrans')->assertSuccessful();

    expect($abandoned->fresh()->status)->toBe(PaymentAttemptStatus::Failed)
        ->and($recent->fresh()->status)->toBe(PaymentAttemptStatus::Pending);
});

test('an attempt confirmed while the job runs is not failed by its stale copy', function () {
    $payment = pendingMidtransPayment('POK-AAAAAA-DP-1', ['created_at' => now()->subDays(2)]);
    $loadedByTheJob = Payment::findOrFail($payment->id);

    $payment->order->recordPayment($payment);
    $loadedByTheJob->markFailed();

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Paid);
});

test('one payment Midtrans cannot answer for does not stop the others', function () {
    config(['services.midtrans.server_key' => 'SB-Mid-server-test', 'services.midtrans.client_key' => 'SB-Mid-client-test']);
    Exceptions::fake();

    $unreachable = pendingMidtransPayment('POK-AAAAAA-DP-1', ['created_at' => now()->subDays(2)]);
    $settled = pendingMidtransPayment('POK-BBBBBB-DP-1');

    Http::fake([
        statusUrl('POK-AAAAAA-DP-1') => Http::failedConnection(),
        statusUrl('POK-BBBBBB-DP-1') => Http::response(gatewayStatus('POK-BBBBBB-DP-1', 'settlement')),
    ]);

    $this->artisan('payments:sync-midtrans')
        ->expectsOutputToContain('Midtrans could not be reached for 1 payment')
        ->assertSuccessful();

    expect($unreachable->fresh()->status)->toBe(PaymentAttemptStatus::Pending)
        ->and($settled->fresh()->status)->toBe(PaymentAttemptStatus::Paid);

    Exceptions::assertReported(ConnectionException::class);
});

test('without Midtrans keys the sync asks nothing', function () {
    config(['services.midtrans.server_key' => null]);
    Http::fake();
    pendingMidtransPayment('POK-AAAAAA-DP-1');

    $this->artisan('payments:sync-midtrans')->expectsOutputToContain('Midtrans is not set up')->assertSuccessful();

    Http::assertNothingSent();
});

test('reminders go to buyers with a payment due, 1 and 3 days after the order last changed', function () {
    $this->travelTo('2026-10-24 09:00');

    $open = Batch::factory()->open()->create();
    $remind = fn (array $attributes = [], ?Batch $batch = null) => Order::factory()->for($batch ?? $open)->create([
        'customer_email' => fake()->unique()->safeEmail(),
        'dp_amount' => 50000,
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
        ...$attributes,
    ]);

    $due = [
        'unpaid' => $remind(),
        'final payment' => $remind(['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Ready]),
        'closed batch' => $remind(batch: Batch::factory()->closed()->create()),
        'rejected proof' => $remind(),
        'three days after' => $remind(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)->startOfDay()]),
        'ready three days ago' => $remind(['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Ready, 'created_at' => now()->subWeeks(2), 'updated_at' => now()->subDays(3)]),
    ];
    Payment::factory()->for($due['rejected proof'])->create(['status' => PaymentAttemptStatus::Rejected]);

    $skipped = [
        'ordered today' => $remind(['created_at' => now()->subHours(2), 'updated_at' => now()->subHours(2)]),
        'two days after' => $remind(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]),
        'four days after' => $remind(['created_at' => now()->subDays(4), 'updated_at' => now()->subDays(3)->startOfDay()->subSecond()]),
        'two weeks after' => $remind(['created_at' => now()->subWeeks(2), 'updated_at' => now()->subWeeks(2)]),
        'no email' => $remind(['customer_email' => null]),
        'down payment, not ready' => $remind(['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Processing]),
        'marked ready today' => $remind(['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000, 'fulfillment_status' => FulfillmentStatus::Ready, 'updated_at' => now()->subHour()]),
        'paid' => $remind(['payment_status' => PaymentStatus::Paid, 'amount_paid' => 200000]),
        'cancelled' => $remind(['fulfillment_status' => FulfillmentStatus::Cancelled]),
        'proof waiting' => $remind(),
        'cancelled batch' => $remind(batch: Batch::factory()->create(['status' => BatchStatus::Cancelled])),
        'completed batch' => $remind(batch: Batch::factory()->create(['status' => BatchStatus::Completed])),
        'suspended seller' => $remind(batch: Batch::factory()->open()->for(Store::factory()->for(User::factory()->suspended()))->create()),
    ];
    Payment::factory()->for($skipped['proof waiting'])->create();

    $this->artisan('orders:send-reminders')->expectsOutputToContain('Sent 6 payment reminders.')->assertSuccessful();

    foreach ($due as $order) {
        Notification::assertSentTo($order, PaymentReminder::class, fn ($notification, array $channels) => $channels === ['mail']);
    }

    foreach ($skipped as $order) {
        Notification::assertNotSentTo($order, PaymentReminder::class);
    }
});

test('the reminder names the payment due and links to the signed order page', function () {
    $store = Store::factory()->create(['name' => 'Jastip Demo']);
    $order = Order::factory()->for(Batch::factory()->for($store))->create([
        'code' => 'K7Q3MX',
        'customer_name' => 'Siti Aminah',
        'subtotal' => 200000,
        'dp_amount' => 50000,
    ]);

    $mail = (new PaymentReminder)->toMail($order);

    expect($mail->subject)->toBe('Reminder: Rp 50.000 due for order K7Q3MX')
        ->and($mail->greeting)->toBe('Hi Siti Aminah,')
        ->and($mail->introLines)->toBe([
            'The down payment of Rp 50.000 for your order K7Q3MX from Jastip Demo is still due.',
            'Already paid by transfer? Upload the proof on your order page so the seller can check it.',
        ])
        ->and($mail->actionText)->toBe('Pay Rp 50.000')
        ->and($mail->actionUrl)->toStartWith(route('orders.track', $order).'?signature=')
        ->and((string) $mail->render())->toContain('Rp 50.000');

    expect((new PaymentReminder)->shouldSend($order, 'mail'))->toBeTrue();

    $store->user->forceFill(['suspended_at' => now()])->save();

    expect((new PaymentReminder)->shouldSend($order->fresh(), 'mail'))->toBeFalse();

    $store->user->forceFill(['suspended_at' => null])->save();
    $order->forceFill(['payment_status' => PaymentStatus::DpPaid, 'amount_paid' => 50000])->save();

    expect((new PaymentReminder)->shouldSend($order->fresh(), 'mail'))->toBeFalse();
});
