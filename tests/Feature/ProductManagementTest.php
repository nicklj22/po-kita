<?php

use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('public');
    $this->store = Store::factory()->create();
    $this->batch = Batch::factory()->for($this->store)->create();
    $this->actingAs($this->store->user);
});

test('a seller can add a product with an image and variants', function () {
    $this->get(route('batches.products.create', $this->batch))->assertOk();

    $this->post(route('batches.products.store', $this->batch), [
        'name' => 'Kaos Polos',
        'price' => '85000',
        'quota' => '',
        'image' => UploadedFile::fake()->image('kaos.png'),
        'variants' => [
            ['id' => '', 'name' => 'M', 'extra_price' => ''],
            ['id' => '', 'name' => 'XL', 'extra_price' => '10000'],
        ],
    ])->assertRedirect(route('batches.show', $this->batch));

    $product = $this->batch->products()->sole();

    expect($product)
        ->name->toBe('Kaos Polos')
        ->price->toBe(85000)
        ->quota->toBeNull()
        ->and($product->variants()->orderBy('id')->get(['name', 'extra_price'])->toArray())->toBe([
            ['name' => 'M', 'extra_price' => 0],
            ['name' => 'XL', 'extra_price' => 10000],
        ]);
    Storage::disk('public')->assertExists($product->image_path);

    $this->get(route('batches.show', $this->batch))
        ->assertSee('Kaos Polos')
        ->assertSee('Rp 85.000')
        ->assertSee('XL (+Rp 10.000)');
});

test('product fields are validated', function (array $fields, string $error) {
    $this->post(route('batches.products.store', $this->batch), [
        'name' => 'Kaos Polos',
        'price' => '85000',
        ...$fields,
    ])->assertSessionHasErrors($error);
})->with([
    'price below 1' => [['price' => '0'], 'price'],
    'quota below 1' => [['quota' => '0'], 'quota'],
    'image not an image' => [fn () => ['image' => UploadedFile::fake()->create('kaos.pdf', 100, 'application/pdf')], 'image'],
    'image over 2 MB' => [fn () => ['image' => UploadedFile::fake()->image('kaos.png')->size(2049)], 'image'],
    'variant without a name' => [['variants' => [['name' => '', 'extra_price' => '0']]], 'variants.0.name'],
    'duplicate variant names' => [['variants' => [['name' => 'M'], ['name' => 'm']]], 'variants.1.name'],
]);

test('editing variants keeps the ones that stay', function () {
    $product = Product::factory()->for($this->batch)->create();
    $medium = ProductVariant::factory()->for($product)->create(['name' => 'M']);
    $large = ProductVariant::factory()->for($product)->create(['name' => 'L']);

    $this->get(route('products.edit', $product))->assertOk();

    $this->put(route('products.update', $product), [
        'name' => $product->name,
        'price' => '90000',
        'quota' => '50',
        'variants' => [
            ['id' => (string) $medium->id, 'name' => 'Medium', 'extra_price' => '5000'],
            ['id' => '', 'name' => 'XL', 'extra_price' => '10000'],
        ],
    ])->assertRedirect(route('batches.show', $this->batch));

    expect($product->refresh())->price->toBe(90000)->quota->toBe(50)
        ->and($medium->refresh())->name->toBe('Medium')->extra_price->toBe(5000)
        ->and($large->fresh())->toBeNull()
        ->and($product->variants()->pluck('name')->sort()->values()->all())->toBe(['Medium', 'XL']);
});

test('a failed save shows the variants the seller submitted', function () {
    $product = Product::factory()->for($this->batch)->create();
    ProductVariant::factory()->for($product)->create(['name' => 'Varian Lama']);

    $this->from(route('products.edit', $product))
        ->followingRedirects()
        ->put(route('products.update', $product), ['name' => $product->name, 'price' => '0'])
        ->assertSee('The price field must be at least 1.')
        ->assertDontSee('Varian Lama');

    $this->from(route('products.edit', $product))
        ->followingRedirects()
        ->put(route('products.update', $product), [
            'name' => $product->name,
            'price' => '0',
            'variants' => [['name' => 'Varian Baru']],
        ])
        ->assertSee('Varian Baru')
        ->assertDontSee('Varian Lama');

    expect($product->variants()->sole()->name)->toBe('Varian Lama');
});

test('a variant from another product cannot be edited through this one', function () {
    $product = Product::factory()->for($this->batch)->create();
    $foreign = ProductVariant::factory()->create(['name' => 'Asli']);

    $this->put(route('products.update', $product), [
        'name' => $product->name,
        'price' => '90000',
        'variants' => [['id' => (string) $foreign->id, 'name' => 'Dibajak']],
    ])->assertSessionHasErrors('variants.0.id');

    expect($foreign->refresh()->name)->toBe('Asli');
});

test('a new image replaces the old file', function () {
    $path = UploadedFile::fake()->image('old.png')->store('products', 'public');
    $product = Product::factory()->for($this->batch)->create(['image_path' => $path]);

    $this->put(route('products.update', $product), [
        'name' => $product->name,
        'price' => (string) $product->price,
        'image' => UploadedFile::fake()->image('new.png'),
    ])->assertRedirect(route('batches.show', $this->batch));

    Storage::disk('public')->assertMissing($path);
    Storage::disk('public')->assertExists($product->refresh()->image_path);
});

test('a product without orders can be deleted with its image', function () {
    $path = UploadedFile::fake()->image('kaos.png')->store('products', 'public');
    $product = Product::factory()->for($this->batch)->has(ProductVariant::factory(), 'variants')->create(['image_path' => $path]);

    $this->delete(route('products.destroy', $product))
        ->assertRedirect(route('batches.show', $this->batch));

    expect($product->fresh())->toBeNull()
        ->and(ProductVariant::query()->exists())->toBeFalse();
    Storage::disk('public')->assertMissing($path);
});

test('a product with orders cannot be deleted', function () {
    $product = Product::factory()->for($this->batch)->create();

    $this->get(route('batches.show', $this->batch))->assertSee('delete-product-'.$product->id);

    OrderItem::factory()->for(Order::factory()->for($this->batch))->for($product)->create();

    $this->get(route('batches.show', $this->batch))
        ->assertOk()
        ->assertDontSee('delete-product-'.$product->id);

    $this->delete(route('products.destroy', $product))->assertForbidden();

    expect($product->fresh())->not->toBeNull();
});

test('an order placed after the delete check keeps the product', function () {
    $product = Product::factory()->for($this->batch)->create();
    OrderItem::factory()->for(Order::factory()->for($this->batch))->for($product)->create();

    expect(fn () => $product->deleteUnlessOrdered())
        ->toThrow(ValidationException::class, 'This product has orders, so it cannot be deleted.');

    expect($product->fresh())->not->toBeNull();
});

test('the batch page runs the same queries for one product or ten', function () {
    $queries = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->store->user->fresh())->get(route('batches.show', $this->batch))->assertOk();

        return count(DB::getQueryLog());
    };

    Product::factory()->for($this->batch)->has(ProductVariant::factory(), 'variants')->create();
    $one = $queries();

    Product::factory()->for($this->batch)->has(ProductVariant::factory()->count(2), 'variants')->count(9)->create();
    OrderItem::factory()->for(Order::factory()->for($this->batch))->for(Product::first())->create();

    expect($queries())->toBe($one);
});

test('a seller cannot change another seller\'s product', function () {
    $other = Product::factory()->create(['name' => 'Punya Orang']);

    $this->get(route('products.edit', $other))->assertForbidden();
    $this->put(route('products.update', $other), ['name' => 'Diubah', 'price' => '1000'])->assertForbidden();
    $this->delete(route('products.destroy', $other))->assertForbidden();

    expect($other->refresh()->name)->toBe('Punya Orang');
});

test('two variants with the same name are refused with a message on the page', function () {
    $batch = Batch::factory()->create();

    $this->actingAs($batch->store->user)
        ->from(route('batches.products.create', $batch))
        ->followingRedirects()
        ->post(route('batches.products.store', $batch), [
            'name' => 'Kaos',
            'price' => 90000,
            'variants' => [['name' => 'M'], ['name' => 'm']],
        ])
        ->assertSee('has a duplicate value');
});
