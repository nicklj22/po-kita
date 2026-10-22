<?php

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Store;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('private');

    $this->order = Order::factory()->create(['code' => 'K7Q3MX', 'subtotal' => 200000, 'dp_amount' => 100000]);
    $this->seller = $this->order->batch->store->user;

    PaymentMethod::factory()->for($this->order->batch->store)->create([
        'provider' => 'BCA',
        'account_name' => 'Jastip Demo',
        'account_number' => '1234567890',
    ]);
});

function uploadProof(Order $order, ?UploadedFile $file = null): TestResponse
{
    return test()->post(URL::signedRoute('orders.payments.manual', $order), [
        'proof' => $file ?? UploadedFile::fake()->image('transfer.jpg'),
    ]);
}

test('a buyer sends a transfer proof for the down payment', function () {
    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertSeeInOrder(['Pay by transfer', 'Send exactly Rp 100.000', 'BCA', 'Jastip Demo', '1234567890', 'Send proof']);

    uploadProof($this->order)
        ->assertRedirectContains(route('orders.track', $this->order))
        ->assertSessionHas('status', 'proof-sent');

    $payment = Payment::sole();

    expect($payment)
        ->type->toBe(PaymentType::Dp)
        ->method->toBe(PaymentChannel::Manual)
        ->amount->toBe(100000)
        ->status->toBe(PaymentAttemptStatus::Pending);

    Storage::disk('private')->assertExists($payment->proof_path);

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertSee('The seller is checking your transfer proof.')
        ->assertDontSee('Send proof');
});

test('a PDF proof is accepted', function () {
    uploadProof($this->order, UploadedFile::fake()->create('transfer.pdf', 300, 'application/pdf'))->assertSessionHasNoErrors();

    expect(Payment::sole()->proof_path)->toEndWith('.pdf');
});

test('the proof must be an image or a PDF up to 2 MB', function (Closure $file, string $message) {
    uploadProof($this->order, $file())->assertSessionHasErrors(['proof' => $message]);

    expect(Payment::count())->toBe(0)
        ->and(Storage::disk('private')->allFiles())->toBe([]);
})->with([
    'a text file' => [fn () => UploadedFile::fake()->create('transfer.txt', 10, 'text/plain'), 'Upload a JPG, PNG, or WebP image, or a PDF.'],
    'an image over 2 MB' => [fn () => UploadedFile::fake()->image('transfer.jpg')->size(2049), 'The file is larger than 2 MB.'],
]);

test('a second proof waits until the seller checks the first, and a paid order takes none', function () {
    uploadProof($this->order);

    uploadProof($this->order)->assertSessionHasErrors(['payment' => 'The seller is still checking your transfer proof.']);

    $paid = Order::factory()->paid()->create();

    uploadProof($paid)->assertSessionHasErrors(['payment' => 'This order has nothing to pay right now.']);

    expect(Payment::count())->toBe(1)
        ->and(Storage::disk('private')->allFiles())->toHaveCount(1);
});

test('payment forms need the signed link', function () {
    $this->post(route('orders.payments.manual', $this->order), ['proof' => UploadedFile::fake()->image('transfer.jpg')])->assertForbidden();
    $this->post(route('orders.payments.midtrans', $this->order))->assertForbidden();

    expect(Payment::count())->toBe(0);
});

test('the seller approves a proof, and approving twice counts once', function () {
    uploadProof($this->order);
    $payment = Payment::sole();

    $this->actingAs($this->seller)->get(route('payments.index'))
        ->assertOk()
        ->assertSeeInOrder(['Proofs to check', 'K7Q3MX', 'Down payment: Rp 100.000']);

    $this->patch(route('payments.approve', $payment))->assertRedirect();
    $this->patch(route('payments.approve', $payment))->assertRedirect();

    expect($payment->fresh())
        ->status->toBe(PaymentAttemptStatus::Paid)
        ->verified_by->toBe($this->seller->id)
        ->and($this->order->fresh())
        ->payment_status->toBe(PaymentStatus::DpPaid)
        ->amount_paid->toBe(100000);
});

test('approving asks first, naming the buyer and the amount', function () {
    uploadProof($this->order);

    $this->actingAs($this->seller)->get(route('payments.index'))
        ->assertSeeInOrder([
            'K7Q3MX', 'Approve',
            'Approve Rp 100.000 from '.e($this->order->customer_name).'?',
            'Check that the money reached your account first. Order K7Q3MX then counts it as paid and the buyer gets an email. This cannot be undone.',
            'Approve payment',
        ], false);
});

test('a proof already checked in another tab is not approved or rejected again', function () {
    uploadProof($this->order);
    $payment = Payment::sole();
    $staleCopy = Payment::sole();

    expect($payment->approve($this->seller))->toBeTrue()
        ->and($staleCopy->reject($this->seller, 'Buram'))->toBeFalse()
        ->and($staleCopy->approve($this->seller))->toBeFalse();

    $this->actingAs($this->seller)
        ->patch(route('payments.reject', $payment), ['reason' => 'Buram'])
        ->assertSessionHasErrors(['payment' => 'The proof for order K7Q3MX was already checked, so nothing changed.']);
    $this->patch(route('payments.approve', $payment))
        ->assertSessionHasErrors(['payment' => 'The proof for order K7Q3MX was already checked, so nothing changed.']);

    expect($payment->fresh())
        ->status->toBe(PaymentAttemptStatus::Paid)
        ->rejection_reason->toBeNull()
        ->and($this->order->fresh()->amount_paid)->toBe(100000);
});

test('a proof for a cancelled order or PO is marked on the payments page', function () {
    uploadProof($this->order);
    $this->order->updateFulfillmentStatus(FulfillmentStatus::Cancelled);

    $this->actingAs($this->seller)->get(route('payments.index'))
        ->assertSeeInOrder(['K7Q3MX', 'Order cancelled', 'If the money reached you, approve it, then refund the buyer from the order page.']);

    $this->order->forceFill(['fulfillment_status' => FulfillmentStatus::Pending])->save();
    $this->order->batch->forceFill(['status' => BatchStatus::Cancelled])->save();

    $this->get(route('payments.index'))->assertSeeInOrder(['K7Q3MX', 'PO cancelled']);

    $this->order->batch->forceFill(['status' => BatchStatus::Open])->save();

    $this->get(route('payments.index'))->assertDontSee(['Order cancelled', 'PO cancelled', 'refund the buyer']);
});

test('orders paid more than their subtotal are listed until completed or refunded', function () {
    $this->order->forceFill(['code' => 'K7Q3MX', 'amount_paid' => 250000, 'payment_status' => PaymentStatus::Paid])->save();
    Order::factory()->for($this->order->batch)->create(['code' => 'PAIDOK', 'subtotal' => 100000, 'amount_paid' => 100000, 'payment_status' => PaymentStatus::Paid]);
    Order::factory()->for($this->order->batch)->create(['code' => 'DONEXX', 'subtotal' => 100000, 'amount_paid' => 150000, 'payment_status' => PaymentStatus::Paid, 'fulfillment_status' => FulfillmentStatus::Completed]);
    Order::factory()->for($this->order->batch)->create(['code' => 'REFUND', 'subtotal' => 100000, 'amount_paid' => 150000, 'payment_status' => PaymentStatus::Refunded, 'fulfillment_status' => FulfillmentStatus::Cancelled]);
    Order::factory()->create(['code' => 'OTHERS', 'subtotal' => 100000, 'amount_paid' => 150000, 'payment_status' => PaymentStatus::Paid]);

    $this->actingAs($this->seller)->get(route('payments.index'))
        ->assertSeeInOrder(['Paid more than the subtotal', 'K7Q3MX', 'Rp 250.000 paid, Rp 50.000 more than the subtotal'])
        ->assertDontSee(['PAIDOK', 'DONEXX', 'REFUND', 'OTHERS']);

    $this->order->forceFill(['amount_paid' => 200000])->save();

    $this->get(route('payments.index'))->assertDontSee('Paid more than the subtotal');
});

test('a buyer in a cancelled PO sees no payment options and cannot send a proof', function () {
    $this->order->batch->forceFill(['status' => BatchStatus::Cancelled])->save();

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertSee('This PO was cancelled. The seller will contact you about your order.')
        ->assertDontSee(['1234567890', 'Send proof', 'Still to pay']);

    uploadProof($this->order)->assertSessionHasErrors(['payment' => 'This order has nothing to pay right now.']);

    expect(Payment::count())->toBe(0);
});

test('a rejected proof shows the reason and the buyer can send a new one', function () {
    uploadProof($this->order);
    $payment = Payment::sole();

    $this->actingAs($this->seller)
        ->patch(route('payments.reject', $payment), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->patch(route('payments.reject', $payment), ['reason' => 'The amount on the proof is Rp 10.000.'])->assertRedirect();
    $this->patch(route('payments.approve', $payment));

    expect($payment->fresh())
        ->status->toBe(PaymentAttemptStatus::Rejected)
        ->rejection_reason->toBe('The amount on the proof is Rp 10.000.')
        ->and($this->order->fresh()->amount_paid)->toBe(0);

    auth()->logout();

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertSeeInOrder(['The seller rejected your last proof', 'The amount on the proof is Rp 10.000.', 'Send proof']);

    uploadProof($this->order)->assertSessionHasNoErrors();

    expect(Payment::where('status', PaymentAttemptStatus::Pending)->count())->toBe(1);
});

test('a seller cannot open or review another seller\'s proof', function () {
    uploadProof($this->order);
    $payment = Payment::sole();
    $other = Store::factory()->create()->user;

    $this->get(route('payments.proof', $payment))->assertRedirect(route('login'));

    $this->actingAs($other)->get(route('payments.proof', $payment))->assertForbidden();
    $this->patch(route('payments.approve', $payment))->assertForbidden();
    $this->patch(route('payments.reject', $payment), ['reason' => 'No.'])->assertForbidden();
    $this->get(route('payments.index'))->assertOk()->assertDontSee('K7Q3MX');

    $this->actingAs($this->seller)->get(route('payments.proof', $payment))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending);
});

test('a seller cannot approve a Midtrans payment', function () {
    $payment = Payment::factory()->midtrans()->for($this->order)->create(['amount' => 100000]);

    $this->actingAs($this->seller)->patch(route('payments.approve', $payment))->assertForbidden();

    expect($payment->fresh()->status)->toBe(PaymentAttemptStatus::Pending);
});

test('the seller asks for the rest when the order is ready', function () {
    uploadProof($this->order);
    $this->actingAs($this->seller)->patch(route('payments.approve', Payment::sole()));

    $this->get(route('payments.index'))->assertSeeInOrder(['Down payments received', 'K7Q3MX', 'Rp 100.000 paid, Rp 100.000 left']);

    $this->patch(route('orders.final-payment', $this->order))->assertSessionHasNoErrors();

    expect($this->order->fresh()->fulfillment_status)->toBe(FulfillmentStatus::Ready);

    auth()->logout();

    $this->get(URL::signedRoute('orders.track', $this->order))->assertSee('Your order is ready. Pay the remaining Rp 100.000.');

    uploadProof($this->order);
    $final = Payment::latest('id')->first();

    expect($final)->type->toBe(PaymentType::Final)->amount->toBe(100000);

    $this->actingAs($this->seller)->patch(route('payments.approve', $final));

    expect($this->order->fresh())
        ->payment_status->toBe(PaymentStatus::Paid)
        ->amount_paid->toBe(200000);
});

test('only the seller can ask for the rest, and only after the down payment', function () {
    $this->actingAs(Store::factory()->create()->user)
        ->patch(route('orders.final-payment', $this->order))
        ->assertForbidden();

    $this->actingAs($this->seller)
        ->patch(route('orders.final-payment', $this->order))
        ->assertSessionHasErrors(['order' => 'Only an order with a paid down payment can be asked for the rest.']);

    expect($this->order->fresh()->fulfillment_status)->toBe(FulfillmentStatus::Pending);
});

test('the payments page shows empty states', function () {
    $this->actingAs($this->seller)->get(route('payments.index'))
        ->assertOk()
        ->assertSee('No proofs to check')
        ->assertSee('No orders waiting for the rest');
});

test('while the seller is suspended, the buyer sees no payment options and cannot send a proof', function () {
    $this->seller->forceFill(['suspended_at' => now()])->save();

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertSee(['This store is not taking payments right now.', "Don't send money for this order until this page shows the payment options again."])
        ->assertDontSee(['1234567890', 'Send proof']);

    uploadProof($this->order)->assertSessionHasErrors(['payment' => 'This store is not taking payments right now.']);

    expect(Payment::count())->toBe(0)
        ->and(Storage::disk('private')->allFiles())->toBe([]);

    $this->seller->forceFill(['suspended_at' => null])->save();

    $this->get(URL::signedRoute('orders.track', $this->order))->assertSee(['1234567890', 'Send proof']);
    uploadProof($this->order)->assertSessionHasNoErrors();

    $this->seller->forceFill(['suspended_at' => now()])->save();

    $this->get(URL::signedRoute('orders.track', $this->order))
        ->assertSee(['This store is not taking payments right now.', 'Your transfer proof from'])
        ->assertDontSee(['1234567890', 'The seller is checking your transfer proof.']);
});

test('a proof sent after the session expired goes back to the tracking page with a message', function () {
    // Outside tests, a form without its session's token is refused before it reaches the controller.
    app()['env'] = 'local';
    $tracking = URL::signedRoute('orders.track', $this->order);

    $this->from($tracking)
        ->post(URL::signedRoute('orders.payments.manual', $this->order), ['proof' => UploadedFile::fake()->image('transfer.jpg')])
        ->assertRedirect($tracking);

    $this->from($tracking)
        ->followingRedirects()
        ->post(URL::signedRoute('orders.payments.manual', $this->order), ['proof' => UploadedFile::fake()->image('transfer.jpg')])
        ->assertOk()
        ->assertSee(['This page was open too long, so your proof was not sent. Choose the file again, then tap Send proof.', 'Send proof']);

    expect($this->order->payments()->count())->toBe(0);
});

test('payment forms are limited per order, with a message', function () {
    $otherOrder = Order::factory()->for($this->order->batch)->create(['subtotal' => 100000]);

    foreach (range(1, 10) as $attempt) {
        uploadProof($this->order);
    }

    uploadProof($this->order)
        ->assertRedirect()
        ->assertSessionHasErrors(['payment' => 'Too many tries for this order. Wait a minute, then try again.']);

    uploadProof($otherOrder)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'proof-sent');
});
