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
use App\Models\Refund;
use App\Models\Store;
use App\Notifications\ItemsUnavailable;
use App\Notifications\OrderReady;
use App\Notifications\RefundSent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Notification::fake();
    Storage::fake('private');

    $this->batch = Batch::factory()->open()->for(Store::factory()->create(['name' => 'Titip Rara']))->create();
    $this->seller = $this->batch->store->user;
    $this->kitKat = Product::factory()->for($this->batch)->create(['name' => 'Kit Kat', 'price' => 50000, 'quota' => 5]);
    $this->mochi = Product::factory()->for($this->batch)->create(['name' => 'Mochi', 'price' => 30000]);
    $this->actingAs($this->seller);

    // 3 Kit Kat and 1 Mochi for Rp 180.000 plus Rp 15.000 shipping.
    $this->makeOrder = function (int $paid = 0, array $attributes = []): Order {
        $order = Order::factory()->for($this->batch)->create(['subtotal' => 180000, 'shipping_fee' => 15000, ...$attributes]);
        OrderItem::factory()->for($order)->create(['product_id' => $this->kitKat->id, 'item_name' => 'Kit Kat', 'unit_price' => 50000, 'qty' => 3]);
        OrderItem::factory()->for($order)->create(['product_id' => $this->mochi->id, 'item_name' => 'Mochi', 'unit_price' => 30000, 'qty' => 1]);

        if ($paid > 0) {
            $order->recordPayment(Payment::factory()->for($order)->create(['amount' => $paid]));
        }

        return $order->refresh();
    };
    $this->missing = fn (Order $order, int $kitKat, int $mochi = 0) => $this->from(route('orders.show', $order))->patch(route('orders.unavailable-items', $order), [
        'unavailable' => array_combine($order->items()->oldest('id')->pluck('id')->all(), [$kitKat, $mochi]),
    ]);
    $this->refund = fn (Order $order) => $this->from(route('orders.show', $order))->patch(route('orders.refund', $order), ['proof' => UploadedFile::fake()->image('refund.jpg')]);
});

test('missing pieces come off the total, and the paid extra is owed back', function () {
    $order = ($this->makeOrder)(195000);

    ($this->missing)($order, 2)->assertSessionHasNoErrors()->assertSessionHas('status', "Items of order {$order->code} saved. The new total is Rp 95.000.");

    expect($order->refresh())
        ->subtotal->toBe(80000)
        ->total()->toBe(95000)
        ->payment_status->toBe(PaymentStatus::Paid)
        ->refundOwed()->toBe(100000);

    $this->get(route('orders.show', $order))->assertSee(['2 pieces are not available', 'Send Rp 100.000 back', 'Proof of the refund', 'Not available: 2 × Kit Kat. New total Rp 95.000']);
    $this->get(URL::signedRoute('orders.track', $order))->assertSee(['2 pieces are not available', 'Paid too much, the seller sends it back', 'Rp 100.000']);
    $this->get(route('batches.orders.index', $this->batch))->assertSee(['Kit Kat ×1, Mochi ×1', 'Rp 100.000 to send back']);
    Notification::assertSentTo($order, ItemsUnavailable::class, fn (ItemsUnavailable $mail) => $mail->toMail($order)->introLines === [
        'Titip Rara could not get: 2 × Kit Kat.',
        'The new total of your order is Rp 95.000.',
        'You paid more than that, so Titip Rara sends the difference back to you.',
    ]);
});

test('the seller uploads the refund proof, and the buyer sees it', function () {
    $order = ($this->makeOrder)(195000);
    $order->setUnavailable([$order->items()->oldest('id')->firstOrFail()->id => 2]);

    ($this->refund)($order)->assertSessionHasNoErrors()->assertSessionHas('status', "Refund of Rp 100.000 for order {$order->code} saved.");

    $refund = Refund::sole();
    Storage::disk('private')->assertExists($refund->proof_path);
    expect($refund->amount)->toBe(100000)
        ->and($order->refresh())
        ->amount_paid->toBe(95000)
        ->payment_status->toBe(PaymentStatus::Paid)
        ->amountDue()->toBe(0)
        ->refundOwed()->toBe(0);

    $this->get(route('orders.show', $order))->assertDontSee('Proof of the refund')->assertSee(['Refunds', 'Refund of Rp 100.000 sent']);
    $this->get(route('orders.refund-proof', [$order, $refund]))->assertOk();
    $this->get(URL::signedRoute('orders.track', $order))->assertSee(['Money sent back to you', 'Rp 100.000'])->assertDontSee('Paid too much');
    $this->get(URL::signedRoute('orders.track.refund-proof', [$order, $refund]))->assertOk();
    Notification::assertSentTo($order, RefundSent::class, fn (RefundSent $mail) => $mail->toMail($order)->introLines[0] === "Titip Rara sent Rp 100.000 back to you for order {$order->code}.");

    // The same money is not sent back twice.
    ($this->refund)($order)->assertSessionHasErrors('order');
    expect(Refund::count())->toBe(1)->and(Storage::disk('private')->allFiles('refunds'))->toHaveCount(1);
});

test('a refund proof opens only for its own seller and through the buyer\'s signed link', function () {
    $order = ($this->makeOrder)(195000);
    $order->setUnavailable([$order->items()->oldest('id')->firstOrFail()->id => 1]);
    ($this->refund)($order);
    $refund = Refund::sole();
    $other = ($this->makeOrder)();

    $this->get(route('orders.refund-proof', [$other, $refund]))->assertNotFound();
    $this->get(URL::signedRoute('orders.track.refund-proof', [$other, $refund]))->assertNotFound();
    $this->get(route('orders.track.refund-proof', [$order, $refund]))->assertForbidden();

    $this->actingAs(Store::factory()->create()->user);
    $this->get(route('orders.refund-proof', [$order, $refund]))->assertForbidden();
    ($this->missing)($order, 1)->assertForbidden();
});

test('the rest to pay goes down when only the down payment was paid', function () {
    $order = ($this->makeOrder)(60000, ['dp_amount' => 60000]);

    ($this->missing)($order, 1)->assertSessionHasNoErrors();

    expect($order->refresh())->payment_status->toBe(PaymentStatus::DpPaid)->amountDue()->toBe(85000)->refundOwed()->toBe(0);
    $this->get(route('orders.show', $order))->assertDontSee('Proof of the refund');
});

test('an unpaid order never asks for a down payment above its items', function () {
    $order = ($this->makeOrder)(0, ['dp_amount' => 90000]);

    ($this->missing)($order, 3)->assertSessionHasNoErrors();

    expect($order->refresh())->dp_amount->toBe(30000)->payment_status->toBe(PaymentStatus::Unpaid)->amount_paid->toBe(0);
});

test('a found piece can be put back, and the buyer then owes it', function () {
    $order = ($this->makeOrder)(195000);
    ($this->missing)($order, 1);
    ($this->refund)($order);

    ($this->missing)($order, 0)->assertSessionHasNoErrors();

    expect($order->refresh())->total()->toBe(195000)->payment_status->toBe(PaymentStatus::DpPaid)->amountDue()->toBe(50000);
    $this->get(route('orders.show', $order))->assertSee('All items are available again, new total Rp 195.000');
    Notification::assertSentToTimes($order, ItemsUnavailable::class, 1);
});

test('the down payment counts in full again once the pieces are found after all', function () {
    $order = ($this->makeOrder)(0, ['dp_amount' => 90000]);

    ($this->missing)($order, 3);
    ($this->missing)($order, 0)->assertSessionHasNoErrors();

    expect($order->refresh())->total()->toBe(195000)->dp_amount->toBe(90000);
});

test('a piece put back on a ready order asks the buyer for the money', function () {
    $order = ($this->makeOrder)(195000, ['fulfillment_status' => FulfillmentStatus::Ready]);
    ($this->missing)($order, 1);
    ($this->refund)($order);
    Notification::assertNotSentTo($order, OrderReady::class);

    ($this->missing)($order, 0)->assertSessionHasNoErrors();

    $mail = Notification::sent($order, OrderReady::class)->sole()->toMail($order->fresh());
    expect($mail->actionText)->toBe('Pay Rp 50.000');
});

test('saving the same numbers again changes nothing', function () {
    $order = ($this->makeOrder)(195000);
    ($this->missing)($order, 1);
    ($this->missing)($order, 1)->assertSessionHasNoErrors();

    Notification::assertSentToTimes($order, ItemsUnavailable::class, 1);
    expect($order->events()->where('type', 'items_changed')->count())->toBe(1);
});

test('at least one piece stays, and no more can be missing than were ordered', function () {
    $order = ($this->makeOrder)();

    ($this->missing)($order, 3, 1)->assertSessionHasErrors(['unavailable' => 'Nothing would be left in this order. Cancel it instead.']);
    ($this->missing)($order, 4)->assertSessionHasErrors('unavailable.'.$order->items()->oldest('id')->firstOrFail()->id);
    ($this->missing)($order, -1)->assertSessionHasErrors();

    expect($order->refresh()->subtotal)->toBe(180000);
});

test('the dialog opens again after an error, with the numbers the seller typed', function () {
    $order = ($this->makeOrder)();
    $opens = 'data-open';

    $this->get(route('orders.show', $order))->assertDontSee($opens, false);
    $this->followingRedirects();
    ($this->missing)($order, 3, 1)->assertSee($opens, false)->assertSeeInOrder(['value="3"', 'value="1"', 'Nothing would be left in this order. Cancel it instead.'], false);
    $this->followingRedirects();
    ($this->missing)($order, 4)->assertSee($opens, false)->assertSee('value="4"', false);
});

test('the error in the dialog keeps a red that is readable on the dark theme', function () {
    $this->followingRedirects();
    ($this->missing)(($this->makeOrder)(), 3, 1)->assertSee('<p class="text-danger-emphasis" role="alert">Nothing would be left in this order.', false);
});

test('items cannot change once the order is sent or no longer active', function (array $attributes) {
    $order = ($this->makeOrder)();
    $order->forceFill($attributes)->save();

    ($this->missing)($order, 1)->assertSessionHasErrors(['unavailable' => 'The items of this order can no longer change.']);
    $this->get(route('orders.show', $order))->assertDontSee('Item not available?');
})->with([
    'shipped' => [['fulfillment_status' => FulfillmentStatus::Shipped]],
    'cancelled' => [['fulfillment_status' => FulfillmentStatus::Cancelled]],
    'expired' => [['payment_status' => PaymentStatus::Expired, 'payment_due_at' => '2026-12-01 10:00:00']],
]);

test('items cannot change once the PO is cancelled', function () {
    $order = ($this->makeOrder)();
    $this->batch->forceFill(['status' => BatchStatus::Cancelled])->save();

    ($this->missing)($order, 1)->assertSessionHasErrors('unavailable');
});

test('the shipping fee is set before money goes back, so it comes off the refund', function () {
    $order = ($this->makeOrder)(180000, ['shipping_fee' => null]);
    $order->setUnavailable([$order->items()->oldest('id')->firstOrFail()->id => 1]);

    $this->get(route('orders.show', $order))->assertSee('Set the shipping fee first, so it comes off the refund.')->assertDontSee('Proof of the refund');
    ($this->refund)($order)->assertSessionHasErrors(['order' => 'Set the shipping fee first, so it comes off the refund.']);

    $order->setShippingFee(15000);
    ($this->refund)($order)->assertSessionHasNoErrors();
    expect(Refund::sole()->amount)->toBe(35000);
});

test('a cancelled order after a partial refund sends back only what is left', function () {
    $order = ($this->makeOrder)(195000);
    ($this->missing)($order, 1);
    ($this->refund)($order);
    $order->refresh()->updateFulfillmentStatus(FulfillmentStatus::Cancelled);
    ($this->refund)($order)->assertSessionHasNoErrors();

    expect(Refund::pluck('amount')->all())->toBe([50000, 145000])->and($order->refresh()->payment_status)->toBe(PaymentStatus::Refunded);
});

test('missing pieces leave the recap, exports and labels but keep their quota', function () {
    $order = ($this->makeOrder)(195000);
    ($this->missing)($order, 2, 1);

    expect($this->batch->recap()->map(fn (array $product) => [$product['product']->name, $product['qty'], $product['total']])->all())->toBe([['Kit Kat', 1, 50000]])
        ->and($this->batch->products()->withHeldQuantity()->oldest('id')->firstOrFail()->remainingQuota())->toBe(2);

    $rows = exportedRows($this->get(route('batches.export', ['batch' => $this->batch, 'report' => 'orders', 'format' => 'xlsx'])));
    expect($rows[0]['Items'])->toBe('Kit Kat x1');

    foreach (['exports.labels', 'exports.orders'] as $view) {
        $this->view($view, ['batch' => $this->batch, 'orders' => $this->batch->orders()->with('items')->get()])->assertSee('Kit Kat')->assertDontSee('Mochi');
    }
});

test('money sent back is not revenue', function () {
    $order = ($this->makeOrder)(195000);
    ($this->missing)($order, 1);
    ($this->refund)($order);

    $page = $this->get(route('dashboard'))->assertOk();
    expect($page->viewData('revenue'))->toBe(145000)
        ->and($page->viewData('revenueDays')->last()['amount'])->toBe(145000);
});

test('a proof sent for the old amount still counts, and the extra is owed back', function () {
    $order = ($this->makeOrder)();
    $payment = Payment::factory()->for($order)->create(['amount' => 195000, 'status' => PaymentAttemptStatus::Pending]);
    ($this->missing)($order, 1);

    $this->patch(route('payments.approve', $payment))->assertSessionHasNoErrors();

    expect($order->refresh()->refundOwed())->toBe(50000);
});
