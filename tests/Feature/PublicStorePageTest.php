<?php

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Store;

test('the store page lists the store\'s open batches', function () {
    $store = Store::factory()->verified()->create(['name' => 'Jastip Tokyo']);
    Batch::factory()->for($store)->open()->create(['title' => 'PO Snack Jepang']);
    Batch::factory()->for($store)->open()->create(['title' => 'PO Coming Soon', 'opens_at' => now()->addDay()]);
    Batch::factory()->for($store)->create(['title' => 'PO Draft']);
    Batch::factory()->for($store)->closed()->create(['title' => 'PO Closed']);
    Batch::factory()->for($store)->open()->create(['title' => 'PO Past Deadline', 'closes_at' => now()->subMinute()]);
    Batch::factory()->for($store)->create(['title' => 'PO Cancelled', 'status' => BatchStatus::Cancelled]);

    $this->get(route('stores.public', $store))
        ->assertOk()
        ->assertSee('<meta property="og:title" content="Jastip Tokyo" />', false)
        ->assertSee('Verified')
        ->assertSee('PO Snack Jepang')
        ->assertSee('PO Coming Soon')
        ->assertDontSee('PO Draft')
        ->assertDontSee('PO Closed')
        ->assertDontSee('PO Past Deadline')
        ->assertDontSee('PO Cancelled');
});

test('a store with no open batches says so', function () {
    $store = Store::factory()->create();

    $this->get(route('stores.public', $store))
        ->assertOk()
        ->assertDontSee('Verified')
        ->assertSee('No open POs right now');
});

test('a suspended seller\'s store takes no orders', function () {
    $store = Store::factory()->create();
    $store->user->forceFill(['suspended_at' => now()])->save();
    Batch::factory()->for($store)->open()->create(['title' => 'PO Snack Jepang']);

    $this->get(route('stores.public', $store))
        ->assertOk()
        ->assertSee('This store is not taking orders right now.')
        ->assertDontSee('PO Snack Jepang');
});

test('an unknown store link is not found', function () {
    $this->get('/stores/no-such-store')->assertNotFound();
});
