<?php

use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Notifications\NewOrder;
use App\Notifications\ProofUploaded;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->store = Store::factory()->create();
    $this->seller = $this->store->user;
    $this->batch = Batch::factory()->for($this->store)->open()->create(['title' => 'PO Snack Jepang']);
});

/**
 * @return array<string, mixed>
 */
function orderForm(Product $product, int $qty): array
{
    return [
        'items' => [['product_id' => $product->id, 'variant_id' => '', 'qty' => (string) $qty]],
        'customer_name' => 'Siti Aminah',
        'customer_whatsapp' => '081234567890',
        'customer_email' => '',
        'shipping_address' => 'Jl. Mawar No. 5, Bandung',
    ];
}

test('a new order notifies the seller, and a refused one does not', function () {
    Notification::fake();
    $product = Product::factory()->for($this->batch)->create(['price' => 45000, 'quota' => 2]);

    $this->post(route('checkout.store', $this->batch), orderForm($product, 3))->assertSessionHasErrors('order');
    Notification::assertNothingSent();

    $this->post(route('checkout.store', $this->batch), orderForm($product, 2))->assertSessionHasNoErrors();
    $order = Order::sole();

    Notification::assertSentTo($this->seller, NewOrder::class, function (NewOrder $notification, array $channels) use ($order) {
        expect($channels)->toBe(['database'])
            ->and($notification->toArray($this->seller))->toBe([
                'title' => "New order {$order->code}",
                'body' => 'Siti Aminah ordered Rp 90.000 from PO Snack Jepang.',
                'url' => "/orders/{$order->id}",
            ]);

        return $notification->order->is($order);
    });
});

test('a transfer proof notifies the seller', function () {
    Notification::fake();
    Storage::fake('private');
    PaymentMethod::factory()->for($this->store)->create();
    $order = Order::factory()->for($this->batch)->create(['customer_name' => 'Siti Aminah', 'subtotal' => 200000, 'dp_amount' => 50000]);

    $this->post(URL::signedRoute('orders.payments.manual', $order), ['proof' => UploadedFile::fake()->image('transfer.jpg')])
        ->assertSessionHasNoErrors();

    Notification::assertSentTo($this->seller, ProofUploaded::class, fn (ProofUploaded $notification) => $notification->toArray($this->seller) === [
        'title' => "Transfer proof for order {$order->code}",
        'body' => 'Siti Aminah sent a proof for the down payment of Rp 50.000. Check it on the Payments page.',
        'url' => '/payments',
    ]);
});

test('the bell counts unread notifications, and opening one marks it read', function () {
    $order = Order::factory()->for($this->batch)->create(['code' => 'K7Q3MX']);
    $this->seller->notify(new NewOrder($order));
    $this->travel(1)->minute();
    $this->seller->notify(new ProofUploaded(Payment::factory()->for($order)->create()));

    $this->actingAs($this->seller)
        ->get(route('dashboard'))
        ->assertSee('Notifications, 2 unread')
        ->assertSee(route('notifications.index'));

    $this->get(route('notifications.index'))
        ->assertOk()
        ->assertSeeInOrder(['Notifications', '2 unread', 'Mark all as read', 'Transfer proof for order K7Q3MX', 'New', 'New order K7Q3MX', 'New']);

    $newOrder = $this->seller->notifications()->where('type', NewOrder::class)->sole();

    $this->get(route('notifications.show', $newOrder->id))->assertRedirect("/orders/{$order->id}");

    expect($newOrder->fresh()->read_at)->not->toBeNull();

    $this->get(route('dashboard'))->assertSee('Notifications, 1 unread');
});

test('mark all as read clears the count', function () {
    $order = Order::factory()->for($this->batch)->create();
    $this->seller->notify(new NewOrder($order));
    $this->seller->notify(new NewOrder($order));

    $this->actingAs($this->seller)
        ->post(route('notifications.read'))
        ->assertRedirect(route('notifications.index'))
        ->assertSessionHas('status', 'All notifications are marked as read.');

    expect($this->seller->unreadNotifications()->count())->toBe(0);

    $this->get(route('notifications.index'))
        ->assertSee('Nothing unread')
        ->assertDontSee('Mark all as read')
        ->assertDontSee('Notifications, 2 unread');
});

test('notifications are listed newest first, 20 to a page', function () {
    $order = Order::factory()->for($this->batch)->create();

    foreach (range(1, 21) as $minutes) {
        $this->travelTo(now()->addMinute());
        $this->seller->notify(new NewOrder($order));
    }

    $this->actingAs($this->seller)
        ->get(route('notifications.index'))
        ->assertSee('Page 1 of 2');

    expect($this->seller->notifications()->paginate(20)->first()->created_at->isSameMinute(now()))->toBeTrue();
});

test('the notifications page has an empty state', function () {
    $this->actingAs($this->seller)
        ->get(route('notifications.index'))
        ->assertSee(['No notifications yet', 'Nothing unread'])
        ->assertDontSee('Mark all as read');
});

test('a seller cannot open another seller\'s notification', function () {
    $this->seller->notify(new NewOrder(Order::factory()->for($this->batch)->create()));
    $notification = $this->seller->notifications()->sole();

    $this->actingAs(Store::factory()->create()->user)
        ->get(route('notifications.show', $notification->id))
        ->assertNotFound();

    expect($notification->fresh()->read_at)->toBeNull();
});

test('admins have no bell', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee(route('notifications.index'));
});
