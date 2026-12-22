<?php

use App\Enums\BatchStatus;
use App\Enums\DpType;
use App\Models\Batch;
use App\Models\OldLink;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');

    $this->batch = Batch::factory()->create([
        'title' => 'PO Snack Batch 9',
        'slug' => 'po-snack-batch-9',
        'opens_at' => '2026-11-01 08:00',
        'closes_at' => '2026-11-11 21:00',
        'status' => BatchStatus::Completed,
        'dp_type' => DpType::Percent,
        'dp_value' => 50,
        'payment_window_hours' => 24,
        'flat_shipping_fee' => 15000,
        'allow_pickup' => true,
        'pickup_location' => 'Stasiun Tebet',
    ]);
    $this->actingAs($this->batch->store->user);
});

test('a copy is a draft with the same settings and products, and no orders', function () {
    $this->travelTo('2026-12-23 09:15:40');
    Storage::disk('public')->put('products/kitkat.jpg', 'image');
    $product = Product::factory()->for($this->batch)->create(['name' => 'Kit Kat', 'price' => 95000, 'quota' => 40, 'image_path' => 'products/kitkat.jpg']);
    $product->variants()->createMany([['name' => 'Matcha'], ['name' => 'Sake', 'extra_price' => 10000]]);
    Product::factory()->for($this->batch)->create(['name' => 'Mochi', 'image_path' => null]);
    OrderItem::factory()->for(Order::factory()->for($this->batch)->create())->create(['product_id' => $product->id]);

    $response = $this->post(route('batches.duplicate', $this->batch));
    $copy = Batch::latest('id')->firstOrFail();
    $response->assertRedirect(route('batches.edit', $copy));
    $this->get(route('batches.edit', $copy))->assertSee('This is a copy of PO Snack Batch 9.');

    expect($copy)
        ->id->not->toBe($this->batch->id)
        ->title->toBe('PO Snack Batch 10')
        ->slug->toBe('po-snack-batch-10')
        ->status->toBe(BatchStatus::Draft)
        ->and($copy->opens_at->format('Y-m-d H:i:s'))->toBe('2026-12-23 09:15:00')
        ->and($copy->closes_at->format('Y-m-d H:i:s'))->toBe('2027-01-03 21:00:00')
        ->and($copy->only(['store_id', 'dp_type', 'dp_value', 'payment_window_hours', 'allow_shipping', 'flat_shipping_fee', 'allow_pickup', 'pickup_location']))
        ->toEqual($this->batch->fresh()->only(['store_id', 'dp_type', 'dp_value', 'payment_window_hours', 'allow_shipping', 'flat_shipping_fee', 'allow_pickup', 'pickup_location']))
        ->and($copy->orders()->count())->toBe(0)
        ->and($copy->products()->orderBy('id')->pluck('name')->all())->toBe(['Kit Kat', 'Mochi']);

    $kitKat = $copy->products()->orderBy('id')->firstOrFail();
    expect($kitKat->only(['price', 'quota']))->toBe(['price' => 95000, 'quota' => 40])
        ->and($kitKat->variants()->orderBy('id')->get()->map->only(['name', 'extra_price'])->all())->toBe([['name' => 'Matcha', 'extra_price' => 0], ['name' => 'Sake', 'extra_price' => 10000]])
        ->and($kitKat->image_path)->toEndWith('.jpg')->not->toBe('products/kitkat.jpg');

    // Each has its own file, so removing the copy leaves the original's image.
    Storage::disk('public')->assertExists($kitKat->image_path);
    $this->delete(route('products.destroy', $kitKat))->assertSessionHasNoErrors();
    Storage::disk('public')->assertExists('products/kitkat.jpg');
});

test('a copy gets a link that no batch uses or used', function () {
    Batch::factory()->create(['slug' => 'po-snack-batch-10']);
    OldLink::query()->create(['slug' => 'po-snack-batch-10-2', 'batch_id' => Batch::factory()->create()->id]);

    $this->post(route('batches.duplicate', $this->batch))->assertSessionHasNoErrors();

    expect(Batch::latest('id')->firstOrFail()->slug)->toBe('po-snack-batch-10-3');
});

test('the number at the end of the title goes up, but a year stays', function (string $title, string $expected) {
    $this->batch->update(['title' => $title]);
    $this->post(route('batches.duplicate', $this->batch))->assertSessionHasNoErrors();

    expect(Batch::latest('id')->firstOrFail()->title)->toBe($expected);
})->with([
    ['PO Kaos Angkatan 2026', 'PO Kaos Angkatan 2026'],
    ['PO Totebag', 'PO Totebag'],
    ['PO 3 Rasa', 'PO 3 Rasa'],
    ['Batch 99', 'Batch 100'],
]);

test('a missing image does not stop the copy', function () {
    Product::factory()->for($this->batch)->create(['image_path' => 'products/gone.jpg']);

    $this->post(route('batches.duplicate', $this->batch))->assertSessionHasNoErrors();

    expect(Batch::latest('id')->firstOrFail()->products()->sole()->image_path)->toBeNull();
});

test('a seller cannot copy another seller\'s batch', function () {
    $this->actingAs(Store::factory()->create()->user)->post(route('batches.duplicate', $this->batch))->assertForbidden();

    expect(Batch::count())->toBe(1);
});
