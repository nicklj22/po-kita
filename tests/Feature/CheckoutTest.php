<?php

use App\Actions\PlaceOrder;
use App\Enums\BatchStatus;
use App\Enums\DpType;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->batch = Batch::factory()->open()->create();
    $this->product = Product::factory()->for($this->batch)->create(['name' => 'Kitkat Matcha', 'price' => 45000]);
});

/**
 * @param  array<int, array<string, mixed>>  $items
 * @return array<string, mixed>
 */
function checkoutData(array $items, array $overrides = []): array
{
    return [
        'items' => $items,
        'customer_name' => 'Siti Aminah',
        'customer_whatsapp' => '0812-3456-7890',
        'customer_email' => 'Siti@Mail.com',
        'shipping_address' => "Jl. Mawar No. 5\nBandung 40115",
        ...$overrides,
    ];
}

function holdQuantity(Product $product, int $qty, array $order = []): void
{
    OrderItem::factory()
        ->for(Order::factory()->for($product->batch)->create($order))
        ->for($product)
        ->create(['qty' => $qty]);
}

test('a buyer places an order with names and prices copied from the products', function () {
    $this->batch->update(['dp_type' => DpType::Percent, 'dp_value' => 50]);
    $hoodie = Product::factory()->for($this->batch)->create(['name' => 'Hoodie', 'price' => 150000]);
    $xl = ProductVariant::factory()->for($hoodie)->create(['name' => 'XL', 'extra_price' => 10000]);

    $response = $this->withSession(["carts.{$this->batch->id}" => [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 1]]])
        ->post(route('checkout.store', $this->batch), checkoutData([
            ['product_id' => $this->product->id, 'variant_id' => '', 'qty' => '2'],
            ['product_id' => $hoodie->id, 'variant_id' => $xl->id, 'qty' => '1'],
        ]));

    $order = Order::sole();

    $response->assertRedirectContains(route('orders.track', $order))
        ->assertRedirectContains('signature=')
        ->assertSessionMissing("carts.{$this->batch->id}");

    expect($order->code)->toMatch('/^[2-9A-HJ-NP-Z]{6}$/')
        ->and($order->customer_whatsapp)->toBe('6281234567890')
        ->and($order->customer_email)->toBe('siti@mail.com')
        ->and($order->subtotal)->toBe(250000)
        ->and($order->dp_amount)->toBe(125000)
        ->and($order->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($order->items->pluck('item_name', 'unit_price')->all())->toBe([45000 => 'Kitkat Matcha', 160000 => 'Hoodie (XL)']);

    $hoodie->update(['name' => 'Hoodie v2', 'price' => 999000]);

    expect($order->items()->where('variant_id', $xl->id)->sole())
        ->item_name->toBe('Hoodie (XL)')
        ->unit_price->toBe(160000);
});

test('an order placed after the deadline is rejected', function () {
    $this->batch->update(['closes_at' => now()->subMinute()]);

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 1]]))
        ->assertSessionHasErrors(['order' => 'This PO is no longer taking orders.']);

    expect(Order::count())->toBe(0);
});

test('a suspended seller takes no orders', function () {
    $this->batch->store->user->forceFill(['suspended_at' => now()])->save();

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 1]]))
        ->assertSessionHasErrors('order');

    expect(Order::count())->toBe(0);
});

test('an order larger than the remaining quota is sold out', function () {
    $this->product->update(['quota' => 5]);
    holdQuantity($this->product, 4);

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 2]]))
        ->assertSessionHasErrors(['order' => 'Kitkat Matcha is almost sold out: only 1 left.']);

    holdQuantity($this->product, 1);

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 1]]))
        ->assertSessionHasErrors(['order' => 'Kitkat Matcha is sold out.']);

    expect(Order::count())->toBe(2);
});

test('an order can take exactly the remaining quota', function () {
    $this->product->update(['quota' => 5]);
    holdQuantity($this->product, 3);

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 2]]))
        ->assertSessionHasNoErrors();

    expect(Order::count())->toBe(2);
});

test('variants share their product quota', function () {
    $this->product->update(['quota' => 3]);
    [$small, $large] = ProductVariant::factory()->for($this->product)->count(2)->sequence(['name' => 'S'], ['name' => 'L'])->create();

    $this->post(route('checkout.store', $this->batch), checkoutData([
        ['product_id' => $this->product->id, 'variant_id' => $small->id, 'qty' => 2],
        ['product_id' => $this->product->id, 'variant_id' => $large->id, 'qty' => 2],
    ]))->assertSessionHasErrors(['order' => 'Kitkat Matcha is almost sold out: only 3 left.']);
});

test('cancelled, expired, and refunded orders release their quota', function () {
    $this->product->update(['quota' => 3]);
    holdQuantity($this->product, 3, ['fulfillment_status' => FulfillmentStatus::Cancelled]);
    holdQuantity($this->product, 3, ['payment_status' => PaymentStatus::Expired]);
    holdQuantity($this->product, 3, ['payment_status' => PaymentStatus::Refunded]);

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 3]]))
        ->assertSessionHasNoErrors();
});

test('items must belong to the batch and match the product variants', function (Closure $item) {
    $this->post(route('checkout.store', $this->batch), checkoutData([$item($this)]))
        ->assertSessionHasErrors(['order' => 'The seller changed some items. Check your order and try again.']);

    expect(Order::count())->toBe(0);
})->with([
    'product from another batch' => fn ($test) => ['product_id' => Product::factory()->create()->id, 'qty' => 1],
    'variant from another product' => fn ($test) => ['product_id' => $test->product->id, 'variant_id' => ProductVariant::factory()->create()->id, 'qty' => 1],
    'product with variants but none chosen' => fn ($test) => ['product_id' => ProductVariant::factory()->for($test->product)->create()->product_id, 'qty' => 1],
]);

test('the buyer details are validated', function () {
    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 0]], [
        'customer_name' => '',
        'customer_whatsapp' => '12345',
        'customer_email' => 'not-an-email',
        'shipping_address' => '',
    ]))->assertSessionHasErrors([
        'items.0.qty',
        'customer_name' => 'The name field is required.',
        'customer_whatsapp' => 'Enter a complete WhatsApp number, such as 081234567890.',
        'customer_email',
        'shipping_address' => 'The shipping address field is required.',
    ]);
});

test('a +62 number is saved without the plus and the email is optional', function () {
    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 1]], [
        'customer_whatsapp' => '+62 812 3456 7890',
        'customer_email' => '',
    ]))->assertSessionHasNoErrors();

    expect(Order::sole())
        ->customer_whatsapp->toBe('6281234567890')
        ->customer_email->toBeNull();
});

test('checkout is limited to 10 orders a minute per browser', function () {
    $this->withCookie(config('session.cookie'), str_repeat('a', 40));

    foreach (range(1, 10) as $attempt) {
        $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 1]]))
            ->assertSessionHasNoErrors();
    }

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 1]]))
        ->assertRedirect()
        ->assertSessionHasErrors(['order' => 'Too many orders at once. Wait a minute, then try again.']);

    expect(Order::count())->toBe(10);
});

test('buyers sharing one mobile carrier address can place 30 orders a minute between them', function () {
    // Without a session cookie, each request is a new browser session, like separate phones behind one address.
    foreach (range(1, 30) as $attempt) {
        $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 1]]))
            ->assertSessionHasNoErrors();
    }

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 1]]))
        ->assertSessionHasErrors(['order' => 'Too many orders at once. Wait a minute, then try again.']);

    expect(Order::count())->toBe(30);
});

test('the checkout page shows the cart and the down payment', function () {
    $this->batch->update(['dp_type' => DpType::Fixed, 'dp_value' => 50000]);

    $this->withSession(["carts.{$this->batch->id}" => [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 3]]])
        ->get(route('checkout.create', $this->batch))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex" />', false)
        ->assertSeeInOrder(['Kitkat Matcha', '3 × Rp 45.000', 'Rp 135.000', 'Down payment, paid now', 'Rp 50.000', 'Rp 85.000']);
});

test('the checkout page sends the buyer back without a cart or an open batch', function () {
    $this->get(route('checkout.create', $this->batch))->assertRedirect(route('batches.public', $this->batch));

    $closed = Batch::factory()->closed()->has(Product::factory())->create();

    $this->withSession(["carts.{$closed->id}" => [['product_id' => $closed->products->first()->id, 'variant_id' => null, 'qty' => 1]]])
        ->get(route('checkout.create', $closed))
        ->assertRedirect(route('batches.public', $closed));
});

test('a seller cannot order from their own draft preview', function () {
    $draft = Batch::factory()->has(Product::factory())->create();

    $this->actingAs($draft->store->user)
        ->post(route('checkout.store', $draft), checkoutData([['product_id' => $draft->products->first()->id, 'qty' => 1]]))
        ->assertSessionHasErrors('order');
});

test('an order is refused when a price changed after the checkout page showed the total', function () {
    $cart = ["carts.{$this->batch->id}" => [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 2]]];

    $this->withSession($cart)->get(route('checkout.create', $this->batch))
        ->assertSee('name="shown_total" value="90000"', false);

    $this->product->update(['price' => 50000]);

    $this->withSession($cart)
        ->from(route('checkout.create', $this->batch))
        ->post(route('checkout.store', $this->batch), checkoutData(
            [['product_id' => $this->product->id, 'variant_id' => '', 'qty' => 2]],
            ['shown_total' => '90000'],
        ))
        ->assertRedirect(route('checkout.create', $this->batch))
        ->assertSessionHasErrors(['order' => 'The seller changed a price. Your total is now Rp 100.000. Check your order, then place it again.']);

    expect(Order::count())->toBe(0);
});

test('an order is placed when the total matches the checkout page', function () {
    $this->post(route('checkout.store', $this->batch), checkoutData(
        [['product_id' => $this->product->id, 'variant_id' => '', 'qty' => 2]],
        ['shown_total' => '90000'],
    ))->assertSessionHasNoErrors();

    expect(Order::sole()->subtotal)->toBe(90000);
});

test('an order form sent after the session expired comes back with its items and the typed details', function () {
    // Outside tests, a form without its session's token is refused before it reaches checkout.
    app()['env'] = 'local';
    $checkout = route('checkout.create', $this->batch);

    $this->from($checkout)
        ->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'variant_id' => '', 'qty' => '2']]))
        ->assertRedirect($checkout);

    $this->from($checkout)
        ->followingRedirects()
        ->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'variant_id' => '', 'qty' => '2']]))
        ->assertOk()
        ->assertSee([
            'This page was open too long, so your order was not placed. Check your details, then place it again.',
            'Kitkat Matcha',
            '2 × Rp 45.000',
            'value="Siti Aminah"',
        ], false);

    expect(Order::count())->toBe(0)
        ->and(session("carts.{$this->batch->id}"))->toBe([['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 2]]);
});

test('an order can total at most Rp 1.000.000.000', function () {
    $this->product->update(['price' => 100000000, 'quota' => null]);

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 11]]))
        ->assertSessionHasErrors(['order' => 'An order can total at most Rp 1.000.000.000. Lower some quantities, or place a second order.']);

    expect(Order::count())->toBe(0);

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 10]]))
        ->assertSessionHasNoErrors();

    expect(Order::sole()->subtotal)->toBe(1000000000);
});

test('checkout checks the batch again inside its transaction', function () {
    $loadedBeforeTheCancel = Batch::find($this->batch->id);
    Batch::whereKey($this->batch->id)->update(['status' => BatchStatus::Cancelled]);

    expect(fn () => app(PlaceOrder::class)($loadedBeforeTheCancel, [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 1]], [
        'customer_name' => 'Siti Aminah',
        'customer_whatsapp' => '6281234567890',
        'customer_email' => null,
        'shipping_address' => 'Jl. Mawar No. 5',
    ]))->toThrow(ValidationException::class, 'This PO is no longer taking orders.');

    expect(Order::count())->toBe(0);
});

test('a WhatsApp number is saved in one format however it is typed', function (string $typed) {
    $this->post(route('checkout.store', $this->batch), checkoutData(
        [['product_id' => $this->product->id, 'variant_id' => '', 'qty' => '1']],
        ['customer_whatsapp' => $typed],
    ))->assertSessionHasNoErrors();

    expect(Order::sole()->customer_whatsapp)->toBe('6281234567890');
})->with(['081234567890', '81234567890', '+62 812-3456-7890', '+62 0812 3456 7890', '6281234567890']);

test('a foreign number is refused, not saved as an Indonesian one', function (string $typed) {
    $this->post(route('checkout.store', $this->batch), checkoutData(
        [['product_id' => $this->product->id, 'variant_id' => '', 'qty' => '1']],
        ['customer_whatsapp' => $typed],
    ))->assertSessionHasErrors('customer_whatsapp');

    expect(Order::count())->toBe(0);
})->with(['Japan' => '+81 90-1234-5678', 'South Korea' => '+82 10-1234-5678', 'Vietnam' => '+84 912 345 678']);

test('a contact field sent as a list is refused instead of crashing', function () {
    $this->post(route('checkout.store', $this->batch), checkoutData(
        [['product_id' => $this->product->id, 'variant_id' => '', 'qty' => '1']],
        ['customer_whatsapp' => ['x']],
    ))->assertSessionHasErrors('customer_whatsapp');
});

test('going back after ordering loads the checkout page again, not a copy from the browser', function () {
    $this->withSession(["carts.{$this->batch->id}" => [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 1]]])
        ->get(route('checkout.create', $this->batch))
        ->assertOk()
        ->assertHeaderContains('Cache-Control', 'no-store');

    $this->post(route('checkout.store', $this->batch), checkoutData([['product_id' => $this->product->id, 'qty' => 1]]));

    $this->get(route('checkout.create', $this->batch))->assertRedirect(route('batches.public', $this->batch));
});

test('the same item sent twice becomes one line, and the limit counts both', function () {
    $line = fn (int $qty) => ['product_id' => $this->product->id, 'variant_id' => '', 'qty' => $qty];

    $this->post(route('checkout.store', $this->batch), checkoutData([$line(60), $line(40)]))
        ->assertSessionHasErrors(['items' => 'You can order at most 99 of one item.']);
    expect(Order::count())->toBe(0);

    $this->post(route('checkout.store', $this->batch), checkoutData([$line(60), $line(39)]))->assertSessionHasNoErrors();
    expect(Order::sole()->items)->toHaveCount(1)
        ->and(Order::sole()->items->sole()->qty)->toBe(99);
});

test('an order is refused when the down payment changed after the checkout page showed it', function () {
    $this->batch->update(['dp_type' => DpType::Percent, 'dp_value' => 50]);
    $this->withSession(["carts.{$this->batch->id}" => [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 2]]])
        ->get(route('checkout.create', $this->batch))
        ->assertSee('name="shown_down_payment" value="45000"', false);

    $data = checkoutData([['product_id' => $this->product->id, 'qty' => 2]], ['shown_total' => 90000, 'shown_down_payment' => 45000]);

    $this->batch->update(['dp_value' => 80]);
    $this->post(route('checkout.store', $this->batch), $data)
        ->assertSessionHasErrors(['order' => 'The seller changed the down payment. It is now Rp 72.000. Check your order, then place it again.']);

    $this->batch->update(['dp_type' => DpType::None, 'dp_value' => 0]);
    $this->post(route('checkout.store', $this->batch), $data)
        ->assertSessionHasErrors(['order' => 'The seller no longer takes a down payment, so you pay the full amount. Check your order, then place it again.']);
    expect(Order::count())->toBe(0);

    $this->batch->update(['dp_type' => DpType::Percent, 'dp_value' => 50]);
    $this->post(route('checkout.store', $this->batch), $data)->assertSessionHasNoErrors();
    expect(Order::sole()->dp_amount)->toBe(45000);
});
