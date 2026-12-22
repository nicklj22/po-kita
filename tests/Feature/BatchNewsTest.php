<?php

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\BatchUpdate;
use App\Models\Order;
use App\Models\Store;
use App\Notifications\BatchAnnouncement;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Notification::fake();

    $this->batch = Batch::factory()->open()->for(Store::factory()->create(['name' => 'Titip Rara']))->create(['title' => 'PO Snack']);
    $this->order = Order::factory()->for($this->batch)->create(['code' => 'K7Q3MX', 'customer_email' => 'siti@mail.com', 'customer_name' => 'Siti']);
    $this->seller = $this->batch->store->user;
    $this->actingAs($this->seller);
});

test('news shows on every order page of the batch and only there', function () {
    $other = Order::factory()->create();

    $this->post(route('batches.updates.store', $this->batch), ['message' => "Barang sudah datang.\nDikirim minggu depan <b>ya</b>."])
        ->assertRedirect(route('batches.show', $this->batch))
        ->assertSessionHas('status', 'News posted on the order pages and emailed to 1 buyer.');

    $this->get(route('batches.show', $this->batch))->assertSee(['News for buyers', 'Barang sudah datang.']);
    $this->get(URL::signedRoute('orders.track', $this->order))->assertSee(['News from the seller', 'Barang sudah datang.'])->assertSee('Dikirim minggu depan <b>ya</b>.')->assertDontSee('<b>ya</b>', false);
    $this->get(URL::signedRoute('orders.track', $other))->assertDontSee('News from the seller');
});

test('the newest news comes first', function () {
    $this->batch->updates()->create(['message' => 'Kabar lama']);
    $this->batch->updates()->create(['message' => 'Kabar baru']);

    $this->get(route('batches.show', $this->batch))->assertSeeInOrder(['Kabar baru', 'Kabar lama']);
    $this->get(URL::signedRoute('orders.track', $this->order))->assertSeeInOrder(['Kabar baru', 'Kabar lama']);
});

test('buyers with an active order get one email each', function () {
    $second = Order::factory()->for($this->batch)->create(['customer_email' => 'siti@mail.com']);
    $rudi = Order::factory()->for($this->batch)->create(['customer_email' => 'rudi@mail.com']);
    Order::factory()->for($this->batch)->create(['customer_email' => null]);
    Order::factory()->for($this->batch)->create(['customer_email' => 'batal@mail.com', 'fulfillment_status' => FulfillmentStatus::Cancelled]);
    Order::factory()->for($this->batch)->create(['customer_email' => 'habis@mail.com', 'payment_status' => PaymentStatus::Expired]);
    Order::factory()->create(['customer_email' => 'lain@mail.com']);

    $this->get(route('batches.show', $this->batch))->assertSee('Also emailed to 2 buyers.');
    $this->post(route('batches.updates.store', $this->batch), ['message' => 'Barang sudah datang.'])->assertSessionHasNoErrors();

    Notification::assertSentTimes(BatchAnnouncement::class, 2);
    Notification::assertSentTo([$second, $rudi], BatchAnnouncement::class);
});

test('the email holds the news line by line and a link to the order', function () {
    $mail = (new BatchAnnouncement(new BatchUpdate(['message' => "Barang sudah datang.\r\n\r\nDikirim minggu depan."])))->toMail($this->order);

    expect($mail->subject)->toBe('News about PO Snack')
        ->and($mail->introLines)->toBe(['Titip Rara posted news about your order K7Q3MX:', 'Barang sudah datang.', 'Dikirim minggu depan.'])
        ->and($mail->actionUrl)->toBe(URL::signedRoute('orders.track', $this->order))
        ->and((string) $mail->render())->toContain('Dikirim minggu depan.');
});

test('a seller can post five times an hour', function () {
    foreach (range(1, 5) as $number) {
        $this->post(route('batches.updates.store', $this->batch), ['message' => "Kabar {$number}"])->assertSessionHasNoErrors();
    }

    $this->from(route('batches.show', $this->batch))->post(route('batches.updates.store', $this->batch), ['message' => 'Kabar 6'])->assertSessionHasErrors('message')->assertSessionHasInput('message', 'Kabar 6');
    expect(BatchUpdate::count())->toBe(5);
});

test('empty or very long news is refused', function (string $message) {
    $this->post(route('batches.updates.store', $this->batch), ['message' => $message])->assertSessionHasErrors('message');

    expect(BatchUpdate::count())->toBe(0);
    Notification::assertNothingSent();
})->with([' ', str_repeat('a', 1001)]);

test('news can be deleted by its own seller only', function () {
    $update = $this->batch->updates()->create(['message' => 'Salah tulis']);
    $stranger = Store::factory()->create();
    $strangersBatch = Batch::factory()->for($stranger)->create();

    $this->actingAs($stranger->user)->post(route('batches.updates.store', $this->batch), ['message' => 'Hai'])->assertForbidden();
    $this->delete(route('batches.updates.destroy', [$this->batch, $update]))->assertForbidden();
    // Through their own batch the news is not found either.
    $this->delete(route('batches.updates.destroy', [$strangersBatch, $update]))->assertNotFound();
    expect(BatchUpdate::count())->toBe(1);

    $this->actingAs($this->seller)->delete(route('batches.updates.destroy', [$this->batch, $update]))->assertSessionHas('status', 'News removed.');
    expect(BatchUpdate::count())->toBe(0);
});

test('a draft has no buyers, so it has no news', function () {
    $draft = Batch::factory()->for($this->batch->store)->create();

    $this->get(route('batches.show', $draft))->assertOk()->assertDontSee('News for buyers');
});
