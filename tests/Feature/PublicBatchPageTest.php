<?php

use App\Enums\BatchStatus;
use App\Enums\DpType;
use App\Models\Batch;
use App\Models\Product;
use App\Models\Store;

test('an open batch has a public page with Open Graph tags', function () {
    $batch = Batch::factory()->open()->has(Product::factory()->state(['name' => 'Kitkat Matcha', 'price' => 45000]))->create(['title' => 'PO Jepang']);

    $this->get(route('batches.public', $batch))
        ->assertOk()
        ->assertSee(url('po/'.$batch->slug))
        ->assertSee('<meta property="og:title" content="PO Jepang" />', false)
        ->assertSee('Kitkat Matcha')
        ->assertSee('Rp 45.000');
});

test('a closed batch says it no longer takes orders', function () {
    $batch = Batch::factory()->closed()->has(Product::factory())->create();

    $this->get(route('batches.public', $batch))
        ->assertOk()
        ->assertSee('This PO is no longer taking orders.');
});

test('a draft batch is visible only to its seller', function () {
    $batch = Batch::factory()->has(Product::factory())->create();

    $this->get(route('batches.public', $batch))->assertNotFound();

    $this->actingAs(Store::factory()->create()->user)
        ->get(route('batches.public', $batch))
        ->assertNotFound();

    $this->actingAs($batch->store->user)
        ->get(route('batches.public', $batch))
        ->assertOk()
        ->assertSee('Preview');
});

test('an open batch shows its cart and down payment terms', function () {
    $batch = Batch::factory()->open()->has(Product::factory())->create(['dp_type' => DpType::Percent, 'dp_value' => 30]);

    $this->get(route('batches.public', $batch))
        ->assertOk()
        ->assertSeeLivewire('batch-cart')
        ->assertSee('Pay a 30% down payment when you order, and the rest when your order is ready.')
        ->assertSee(route('stores.public', $batch->store));
});

test('a cancelled batch says it was cancelled', function () {
    $batch = Batch::factory()->has(Product::factory())->create(['status' => BatchStatus::Cancelled]);

    $this->get(route('batches.public', $batch))
        ->assertOk()
        ->assertSee('This PO was cancelled.')
        ->assertDontSee('Orders close');
});
