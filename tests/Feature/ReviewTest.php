<?php

use App\Enums\FulfillmentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use App\Notifications\NewReview;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Notification::fake();

    $this->store = Store::factory()->create(['name' => 'Titip Rara']);
    $this->seller = $this->store->user;
    $this->batch = Batch::factory()->for($this->store)->create(['title' => 'PO Snack Jepang']);
    $this->completedOrder = fn (array $attributes = []) => Order::factory()->for($this->batch)->paid()
        ->create(['customer_name' => 'Eka Putri', 'fulfillment_status' => FulfillmentStatus::Completed, ...$attributes]);
    $this->track = fn (Order $order) => URL::signedRoute('orders.track', $order);
    $this->review = fn (Order $order, mixed $rating = 4, ?string $comment = 'Dusnya utuh.') => $this->from(($this->track)($order))
        ->post(URL::signedRoute('orders.review', $order), ['rating' => $rating, 'comment' => $comment]);
});

test('the buyer of a completed order reviews it, and the store page shows it', function () {
    $this->travelTo('2026-12-20 10:00');
    $order = ($this->completedOrder)(['code' => 'K7Q3MX', 'customer_whatsapp' => '6281234567890', 'shipping_address' => 'Jl. Raya Darmo No. 18']);

    $this->get(($this->track)($order))->assertSee(['How was your order?', '5 of 5', '1 of 5', 'The store page shows your name as Eka P.', 'Send review']);
    ($this->review)($order, 4, "Dusnya utuh.\r\nTitip lagi nanti.")->assertSessionHasNoErrors()->assertRedirect(($this->track)($order));

    expect(Review::sole())
        ->order_id->toBe($order->id)
        ->rating->toBe(4)
        ->comment->toBe("Dusnya utuh.\nTitip lagi nanti.");

    $this->get(($this->track)($order))->assertSee(['Review saved', 'Your review', 'Save changes'])->assertSee("Dusnya utuh.\nTitip lagi nanti.", false);
    $this->get(route('stores.public', $this->store))
        ->assertOk()
        ->assertSeeInOrder(['Reviews', '4.0', 'of 5, from 1 review', '4 of 5', "Dusnya utuh.\nTitip lagi nanti.", 'Eka P.', 'PO Snack Jepang', '20 Dec 2026'])
        ->assertDontSee(['Eka Putri', 'K7Q3MX', '6281234567890', 'Jl. Raya Darmo']);
});

test('an order cannot be reviewed before it is completed', function (FulfillmentStatus $status) {
    $order = ($this->completedOrder)(['fulfillment_status' => $status]);

    $this->get(($this->track)($order))->assertOk()->assertDontSee(['How was your order?', 'Send review']);
    ($this->review)($order)->assertSessionHasErrors(['review' => 'You can review this order once it is completed.']);

    expect(Review::count())->toBe(0);
    Notification::assertNothingSent();
})->with(array_filter(FulfillmentStatus::cases(), fn (FulfillmentStatus $status) => $status !== FulfillmentStatus::Completed));

test('the database decides whether an order is completed, not an old copy of it', function () {
    $order = ($this->completedOrder)();
    Order::query()->whereKey($order->id)->update(['fulfillment_status' => FulfillmentStatus::Shipped]);

    expect(fn () => $order->saveReview(5, null))->toThrow(ValidationException::class)
        ->and(Review::count())->toBe(0);
});

test('a review needs the signed link of that order', function () {
    $order = ($this->completedOrder)(['code' => 'K7Q3MX']);
    ($this->completedOrder)(['code' => 'P4W8ZN']);

    $this->post(route('orders.review', $order), ['rating' => 5])->assertForbidden();
    $this->post(str_replace('K7Q3MX', 'P4W8ZN', URL::signedRoute('orders.review', $order)), ['rating' => 5])->assertForbidden();
    // The link to the page itself does not open the form's address.
    $this->post(str_replace('/K7Q3MX', '/K7Q3MX/review', ($this->track)($order)), ['rating' => 5])->assertForbidden();

    expect(Review::count())->toBe(0);
});

test('a second review changes the first one, and the seller is told once', function () {
    $order = ($this->completedOrder)(['code' => 'K7Q3MX']);

    ($this->review)($order, 2, 'Dusnya penyok.');
    ($this->review)($order, 5, null)->assertSessionHasNoErrors();

    expect(Review::sole())->rating->toBe(5)->comment->toBeNull();
    Notification::assertSentToTimes($this->seller, NewReview::class, 1);
    Notification::assertSentTo($this->seller, NewReview::class, fn (NewReview $alert, array $channels) => $channels === ['database'] && $alert->toArray($this->seller) === [
        'title' => 'New review for order K7Q3MX',
        'body' => 'Eka Putri gave 2 of 5 for PO Snack Jepang.',
        'url' => "/orders/{$order->id}",
    ]);
    $this->get(($this->track)($order))->assertSee('id="rating-5"', false)->assertDontSee('Dusnya penyok.');
});

test('a rating is a whole number from 1 to 5', function (mixed $rating) {
    $order = ($this->completedOrder)();

    ($this->review)($order, $rating, 'Tulisan yang tidak boleh hilang')
        ->assertRedirect(($this->track)($order))
        ->assertSessionHasErrors(['rating' => 'Choose a rating from 1 to 5.']);

    expect(Review::count())->toBe(0);
})->with([null, 0, 6, -1, '4.5', 'lima']);

test('the lowest and highest rating are accepted', function (int $rating) {
    ($this->review)(($this->completedOrder)(), $rating)->assertSessionHasNoErrors();

    expect(Review::sole()->rating)->toBe($rating);
})->with([1, 5]);

test('a comment has at most 500 characters, and a line break counts as one', function () {
    $order = ($this->completedOrder)();
    $full = str_repeat('é', 249)."\r\n".str_repeat('a', 250);

    ($this->review)($order, 4, $full.'b')->assertSessionHasErrors(['comment' => 'The comment field must not be greater than 500 characters.']);
    expect(Review::count())->toBe(0);

    ($this->review)($order, 4, $full)->assertSessionHasNoErrors();
    expect(mb_strlen((string) Review::sole()->comment))->toBe(500);
});

test('a refused review shows what is wrong and keeps what was typed', function () {
    $order = ($this->completedOrder)();

    $this->followingRedirects();
    ($this->review)($order, null, 'Tulisan yang tidak boleh hilang')->assertSee(['Choose a rating from 1 to 5.', 'Tulisan yang tidak boleh hilang']);

    $this->followingRedirects();
    $page = (string) ($this->review)($order, 2, str_repeat('a', 501))->assertSee('must not be greater than 500 characters')->getContent();

    expect(preg_match_all('/<input\s[^>]*name="rating"[^>]*\schecked/', $page))->toBe(1)
        ->and($page)->toMatch('/<input\s[^>]*value="2"[^>]*\schecked/')
        ->and($page)->toContain(str_repeat('a', 501));
});

test('a comment is shown as plain text everywhere', function () {
    $order = ($this->completedOrder)();
    ($this->review)($order, 1, '<script>alert(1)</script> [klik](https://x.test)');

    foreach ([($this->track)($order), route('stores.public', $this->store)] as $url) {
        $this->get($url)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; [klik](https://x.test)', false)->assertDontSee('<script>alert(1)', false);
    }

    $this->actingAs($this->seller)->get(route('orders.show', $order))->assertSee('&lt;script&gt;alert(1)', false)->assertDontSee('<script>alert(1)', false);
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.reviews.index'))->assertSee('&lt;script&gt;alert(1)', false)->assertDontSee('<script>alert(1)', false);
});

test('a public name never shows the full name or a number', function (string $name, string $short) {
    expect((new Order)->forceFill(['customer_name' => $name])->shortCustomerName())->toBe($short);
})->with([
    ['Eka Putri', 'Eka P.'],
    ['kirana ayu wardhani', 'Kirana W.'],
    ['  Nur   Aisyah ', 'Nur A.'],
    ["Ma'ruf Al-Amin", "Ma'ruf A."],
    ['Émilie Örn', 'Émilie Ö.'],
    ['Sukarno', 'S.'],
    ['081234567890 Budi', 'B.'],
    ['Budi Santoso 081234567890', 'Budi S.'],
    ['081234567890', 'Buyer'],
]);

test('the average and count are only those of the store', function () {
    foreach ([5, 4, 4] as $rating) {
        ($this->review)(($this->completedOrder)(), $rating);
    }
    Review::factory()->create(['rating' => 1, 'comment' => 'Toko lain']);

    $this->get(route('stores.public', $this->store))->assertSeeInOrder(['4.3', 'of 5, from 3 reviews'])->assertDontSee('Toko lain');
    $this->withUnencryptedCookie('locale', 'id')->get(route('stores.public', $this->store))->assertSeeInOrder(['4,3', 'dari 5, dari 3 ulasan']);
});

test('a store without reviews shows no score', function () {
    Review::factory()->create(['rating' => 5]);

    $this->get(route('stores.public', $this->store))->assertSee('No reviews yet')->assertDontSee(['5.0', '0.0', 'of 5']);
});

test('the newest reviews come first, ten to a page', function () {
    foreach (range(1, 11) as $number) {
        ($this->review)(($this->completedOrder)(), 5, "Ulasan nomor {$number}.");
    }

    $this->get(route('stores.public', $this->store))
        ->assertSeeInOrder(['Ulasan nomor 11.', 'Ulasan nomor 10.', 'Ulasan nomor 2.', 'Page 1 of 2', '?page=2#reviews-heading'])
        ->assertDontSee('Ulasan nomor 1.');
    $this->get(route('stores.public', [$this->store, 'page' => 2]))->assertSee(['Ulasan nomor 1.', 'of 5, from 11 reviews']);
    $this->get(route('stores.public', [$this->store, 'page' => 9]))->assertDontSee('No reviews yet');
});

test('the store page of a suspended seller hides the reviews too', function () {
    $order = ($this->completedOrder)();
    ($this->review)($order);
    $this->seller->forceFill(['suspended_at' => now()])->save();

    $this->get(route('stores.public', $this->store))->assertOk()->assertDontSee(['Dusnya utuh.', '4.0', 'No reviews yet']);
    // The buyer can still change it, because the store may come back.
    ($this->review)($order, 1)->assertSessionHasNoErrors();
    expect(Review::sole()->rating)->toBe(1);
});

test('a completed order with a partial refund can be reviewed', function () {
    $order = ($this->completedOrder)(['subtotal' => 100000]);
    $order->forceFill(['amount_paid' => 150000])->save();
    $order->markRefunded('refunds/eka.jpg');

    ($this->review)($order)->assertSessionHasNoErrors();

    expect(Review::count())->toBe(1);
});

test('the seller sees the review but has no way to change or delete it', function () {
    $this->travelTo('2026-12-20 10:00');
    $order = ($this->completedOrder)();
    $this->actingAs($this->seller)->get(route('orders.show', $order))->assertDontSee('Review from the buyer');

    ($this->review)($order, 2);
    $this->get(route('orders.show', $order))->assertSeeInOrder(['Review from the buyer', '2 of 5', 'Dusnya utuh.', 'Sent 20 Dec 2026, 10:00 WIB', 'under the name Eka P. and only the buyer can change it.'])->assertDontSee(', changed');

    $this->travelTo('2026-12-21 09:30');
    ($this->review)($order, 3);
    $this->get(route('orders.show', $order))->assertSee('Sent 20 Dec 2026, 10:00 WIB, changed 21 Dec 2026, 09:30 WIB');

    $this->get(route('admin.reviews.index'))->assertForbidden();
    $this->delete(route('admin.reviews.destroy', Review::sole()))->assertForbidden();
    expect(Review::sole()->rating)->toBe(3);

    // Every address that writes to a review, so a new one cannot slip in without a check here.
    expect(collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_contains($route->uri(), 'review') && ! in_array('GET', $route->methods(), true))->map->getName()->sort()->values()->all())
        ->toBe(['admin.reviews.destroy', 'orders.review']);
});

test('an admin removes an abusive review, and nobody else can', function () {
    $kept = Review::factory()->create(['comment' => 'Ulasan toko lain']);
    $order = ($this->completedOrder)();
    ($this->review)($order, 1, 'Kata-kata kasar');
    $review = $order->review()->sole();

    $this->delete(route('admin.reviews.destroy', $review))->assertRedirect(route('login'));
    expect(Review::count())->toBe(2);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.reviews.index'))
        ->assertOk()
        ->assertSeeInOrder(['Titip Rara', '1 of 5', 'Kata-kata kasar', 'Eka P.', 'Remove this review?', 'Ulasan toko lain'])
        ->assertDontSee('Eka Putri');
    $this->from(route('admin.reviews.index'))->delete(route('admin.reviews.destroy', $review))
        ->assertRedirect(route('admin.reviews.index'))
        ->assertSessionHas('status', 'The review of Titip Rara was removed.');

    expect(Review::sole()->is($kept))->toBeTrue();
    $this->get(route('stores.public', $this->store))->assertSee('No reviews yet')->assertDontSee('Kata-kata kasar');
});

test('the admin page has an empty state', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.reviews.index'))->assertSee('No reviews yet')->assertDontSee('Remove this review?');
});

test('ten tries a minute per order, and the typed review is kept', function () {
    $order = ($this->completedOrder)();

    foreach (range(1, 10) as $ignored) {
        ($this->review)($order)->assertSessionHasNoErrors();
    }

    $this->followingRedirects();
    ($this->review)($order, 1, 'Percobaan kesebelas')->assertSee(['Too many tries for this order. Wait a minute, then try again.', 'Percobaan kesebelas']);
    expect(Review::sole()->rating)->toBe(4);

    ($this->review)(($this->completedOrder)())->assertSessionHasNoErrors();
    $this->travel(61)->seconds();
    ($this->review)($order, 1)->assertSessionHasNoErrors();
});

test('a review sent after the session expired goes back with what was typed', function () {
    $order = ($this->completedOrder)();
    Route::post('track/{order:code}/review', fn () => throw new TokenMismatchException)->middleware('web')->name('orders.review');
    Route::getRoutes()->refreshNameLookups();

    ($this->review)($order, 3, 'Ditulis lama sekali')
        ->assertRedirect(($this->track)($order))
        ->assertSessionHasErrors(['review' => 'This page was open too long, so your review was not saved. Check it, then send it again.'])
        ->assertSessionHasInput('comment', 'Ditulis lama sekali');
});

test('deleting an order deletes its review', function () {
    $review = Review::factory()->create();

    $review->order->delete();

    expect(Review::count())->toBe(0);
});
