<?php

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Notifications\BatchClosed;
use App\Notifications\PaymentReminder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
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

test('the jobs run hourly, and reminders daily at 09:00 WIB', function () {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event) => [Str::afterLast((string) $event->command, ' ') => $event->expression]);

    expect($events->all())->toBe([
        'batches:close' => '0 * * * *',
        'orders:expire-unpaid' => '0 * * * *',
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

test('a batch whose closing time moves while the job runs stays open', function () {
    $batch = Batch::factory()->open()->create(['closes_at' => now()->subMinute()]);
    // The seller saves a later closing time right after the job loaded the batch.
    Batch::retrieved(function (Batch $loaded) {
        Batch::withoutEvents(fn () => Batch::query()->whereKey($loaded->id)->update(['closes_at' => now()->addDay()]));
    });

    $this->artisan('batches:close')->expectsOutputToContain('No batches to close.');

    expect($batch->fresh()->status)->toBe(BatchStatus::Open);
    Notification::assertNothingSent();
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

test('running the reminders twice on one day emails each buyer once', function () {
    $order = Order::factory()->for(Batch::factory()->open())->create(['updated_at' => now()->subDay()]);

    $this->artisan('orders:send-reminders')->expectsOutputToContain('Sent 1 payment reminder.');
    $this->artisan('orders:send-reminders')->expectsOutputToContain('No payment reminders to send.');
    Notification::assertSentToTimes($order, PaymentReminder::class, 1);

    $this->travel(2)->days();
    $this->artisan('orders:send-reminders');
    Notification::assertSentToTimes($order, PaymentReminder::class, 2);
});
