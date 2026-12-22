<?php

use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Livewire\Livewire;

beforeEach(function () {
    $this->batch = Batch::factory()->open()->create();
    $this->product = Product::factory()->for($this->batch)->create(['name' => 'Kitkat Matcha', 'price' => 45000]);
});

test('the cart keeps a live total and saves it in the session', function () {
    Livewire::test('batch-cart', ['batch' => $this->batch])
        ->call('add', $this->product->id, 0)
        ->call('add', $this->product->id, 0)
        ->assertSee('2 items')
        ->assertSee('Rp 90.000')
        ->assertSee(route('checkout.create', $this->batch))
        ->call('remove', $this->product->id, 0)
        ->assertSee('1 item')
        ->assertSee('Rp 45.000');

    expect(session("carts.{$this->batch->id}"))->toBe([['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 1]]);
});

test('the cart prices each variant with its extra price', function () {
    $xl = ProductVariant::factory()->for($this->product)->create(['name' => 'XL', 'extra_price' => 5000]);

    Livewire::test('batch-cart', ['batch' => $this->batch])
        ->assertSee('Rp 50.000')
        ->call('add', $this->product->id, 0)
        ->assertSet('quantities', [])
        ->call('add', $this->product->id, $xl->id)
        ->assertSet('quantities', ["{$this->product->id}-{$xl->id}" => 1])
        ->assertSee('1 item');
});

test('the cart stops at the remaining quota', function () {
    $this->product->update(['quota' => 3]);
    OrderItem::factory()->for(Order::factory()->for($this->batch))->for($this->product)->create(['qty' => 2]);

    Livewire::test('batch-cart', ['batch' => $this->batch])
        ->assertSee('1 left')
        ->call('add', $this->product->id, 0)
        ->call('add', $this->product->id, 0)
        ->assertSet('quantities', ["{$this->product->id}-0" => 1]);
});

test('a sold out product cannot be added', function () {
    $this->product->update(['quota' => 2]);
    OrderItem::factory()->for(Order::factory()->for($this->batch))->for($this->product)->create(['qty' => 2]);

    Livewire::test('batch-cart', ['batch' => $this->batch])
        ->assertSee('Sold out')
        ->call('add', $this->product->id, 0)
        ->assertSet('quantities', []);
});

test('the cart warns when the quota drops below the quantity in the cart', function () {
    $this->product->update(['quota' => 3]);

    $cart = Livewire::test('batch-cart', ['batch' => $this->batch])
        ->call('add', $this->product->id, 0)
        ->call('add', $this->product->id, 0);

    OrderItem::factory()->for(Order::factory()->for($this->batch))->for($this->product)->create(['qty' => 2]);

    $cart->call('$refresh')->assertSee('Lower the quantity to 1 to check out.');
});

test('the cart comes back from the session', function () {
    session()->put("carts.{$this->batch->id}", [['product_id' => $this->product->id, 'variant_id' => null, 'qty' => 4]]);

    Livewire::test('batch-cart', ['batch' => $this->batch])
        ->assertSet('quantities', ["{$this->product->id}-0" => 4])
        ->assertSee('Rp 180.000');
});

test('a batch that is not taking orders has no quantity buttons', function () {
    $closed = Batch::factory()->closed()->has(Product::factory(['name' => 'Pocky']))->create();

    Livewire::test('batch-cart', ['batch' => $closed])
        ->assertSee('Pocky')
        ->assertDontSee('Add one')
        ->call('add', $closed->products->first()->id, 0)
        ->assertSet('quantities', []);
});

test('the cart says when its connection drops', function () {
    $this->get(route('batches.public', $this->batch))
        ->assertSee('onFailure(() => this.offline = true)', false)
        ->assertSee('onSuccess(() => this.offline = false)', false)
        ->assertSee('x-on:offline.window="offline = true"', false)
        ->assertSee('Connection lost')
        ->assertSee('Your cart is saved, so check it once you are back online.');
});

test('a PO waiting for its opening time reloads once orders open', function () {
    $this->batch->update(['opens_at' => now()->addMinutes(5)]);

    $cart = Livewire::test('batch-cart', ['batch' => $this->batch])
        ->assertSeeHtml('wire:poll.30s="reloadOnceOpen"')
        ->call('reloadOnceOpen')
        ->assertNoRedirect();

    $this->travel(6)->minutes();

    $cart->call('reloadOnceOpen')->assertRedirect(route('batches.public', $this->batch));
});

test('the quantity buttons stay usable while a tap is loading, so a quick second tap counts', function () {
    $batch = Batch::factory()->open()->create();
    Product::factory()->for($batch)->create();

    $this->get(route('batches.public', $batch))->assertSee('wire:click="add(', false)->assertDontSee('wire:loading.attr="disabled"', false);
});

test('the closing time counts down on the last day only', function () {
    $this->freezeSecond();
    $soon = Batch::factory()->open()->create(['closes_at' => now()->addHours(2)]);
    $later = Batch::factory()->open()->create(['closes_at' => now()->addDays(3)]);

    $this->get(route('batches.public', $soon))->assertSee('data-countdown="7200">02:00:00', false);
    $this->get(route('batches.public', $later))->assertSee('Closes in 3 days.')->assertDontSee('data-countdown', false);
});

test('an item that sold out while in the cart has to be removed', function () {
    $product = Product::factory()->for($this->batch)->create(['quota' => 2]);
    $cart = Livewire::test('batch-cart', ['batch' => $this->batch])->call('add', $product->id, 0);

    $product->update(['quota' => 0]);

    $cart->call('$refresh')
        ->assertSee('Sold out. Remove it to check out.')
        ->assertDontSee('Lower the quantity to 0');
});
