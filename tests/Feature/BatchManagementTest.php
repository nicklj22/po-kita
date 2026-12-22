<?php

use App\Enums\BatchStatus;
use App\Enums\DpType;
use App\Models\Batch;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Store;

beforeEach(function () {
    $this->store = Store::factory()->create();
    $this->actingAs($this->store->user);
});

/**
 * @return array<string, mixed>
 */
function batchForm(array $overrides = []): array
{
    return [
        'title' => 'PO Kitkat Jepang',
        'slug' => '',
        'opens_at' => now()->format('Y-m-d\TH:i'),
        'closes_at' => now()->addWeek()->format('Y-m-d\TH:i'),
        'dp_type' => 'none',
        'dp_value' => '',
        ...$overrides,
    ];
}

test('a seller can create a batch, add a product, and open it', function () {
    $this->get(route('batches.create'))->assertOk();

    $this->post(route('batches.store'), batchForm([
        'closes_at' => '2030-10-31T20:00',
        'dp_type' => 'percent',
        'dp_value' => '50',
    ]));

    $batch = $this->store->batches()->sole();

    expect($batch)
        ->title->toBe('PO Kitkat Jepang')
        ->slug->toBe('po-kitkat-jepang')
        ->status->toBe(BatchStatus::Draft)
        ->dp_type->toBe(DpType::Percent)
        ->dp_value->toBe(50)
        ->and($batch->closes_at->format('Y-m-d H:i e'))->toBe('2030-10-31 20:00 Asia/Jakarta');

    $this->get(route('batches.show', $batch))
        ->assertOk()
        ->assertSee(url('po/po-kitkat-jepang'));

    Product::factory()->for($batch)->create();
    PaymentMethod::factory()->for($this->store)->create();

    $this->patch(route('batches.status', $batch), ['status' => 'open'])
        ->assertRedirect(route('batches.show', $batch))
        ->assertSessionHasNoErrors();

    expect($batch->refresh()->status)->toBe(BatchStatus::Open)
        ->and($batch->isAcceptingOrders())->toBeTrue();
});

test('the batches page lists only the seller\'s batches', function () {
    Batch::factory()->for($this->store)->create(['title' => 'PO Punyaku']);
    Batch::factory()->create(['title' => 'PO Orang Lain']);

    $this->get(route('batches.index'))
        ->assertOk()
        ->assertSee('PO Punyaku')
        ->assertDontSee('PO Orang Lain');
});

test('a seller can edit a batch', function () {
    $batch = Batch::factory()->for($this->store)->create(['dp_type' => DpType::Fixed, 'dp_value' => 50000]);

    $this->get(route('batches.edit', $batch))->assertOk();

    $this->put(route('batches.update', $batch), batchForm(['title' => 'PO Baru', 'slug' => 'po-baru']))
        ->assertRedirect(route('batches.show', $batch));

    expect($batch->refresh())
        ->title->toBe('PO Baru')
        ->slug->toBe('po-baru')
        ->dp_type->toBe(DpType::None)
        ->dp_value->toBe(0);
});

test('the batch link must be unique', function () {
    Batch::factory()->create(['slug' => 'po-kitkat-jepang']);

    $this->post(route('batches.store'), batchForm())
        ->assertSessionHasErrors(['slug' => 'The batch link has already been taken.']);
});

test('a batch closes after it opens', function () {
    $this->post(route('batches.store'), batchForm([
        'opens_at' => now()->addWeek()->format('Y-m-d\TH:i'),
        'closes_at' => now()->format('Y-m-d\TH:i'),
    ]))->assertSessionHasErrors(['closes_at' => 'The closing time field must be a date after opening time.']);
});

test('the down payment is validated against its type', function (string $type, string $value, bool $valid) {
    $response = $this->post(route('batches.store'), batchForm(['dp_type' => $type, 'dp_value' => $value]));

    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('dp_value');
})->with([
    'percentage of 100' => ['percent', '100', true],
    'percentage over 100' => ['percent', '101', false],
    'fixed amount over 100' => ['fixed', '150000', true],
    'zero' => ['fixed', '0', false],
    'missing amount' => ['percent', '', false],
    'ignored without a down payment' => ['none', 'abc', true],
]);

test('a seller cannot open or change another seller\'s batch', function () {
    $other = Batch::factory()->create(['title' => 'PO Orang Lain']);

    $this->get(route('batches.show', $other))->assertForbidden();
    $this->get(route('batches.edit', $other))->assertForbidden();
    $this->put(route('batches.update', $other), batchForm(['title' => 'Diubah']))->assertForbidden();
    $this->patch(route('batches.status', $other), ['status' => 'cancelled'])->assertForbidden();
    $this->get(route('batches.products.create', $other))->assertForbidden();
    $this->post(route('batches.products.store', $other), ['name' => 'Titipan', 'price' => 1000])->assertForbidden();

    expect($other->refresh())
        ->title->toBe('PO Orang Lain')
        ->status->toBe(BatchStatus::Draft)
        ->and($other->products()->exists())->toBeFalse();
});

test('invalid status changes are rejected', function (BatchStatus $from, BatchStatus $to) {
    $batch = Batch::factory()->for($this->store)->has(Product::factory())->create(['status' => $from]);

    $this->patch(route('batches.status', $batch), ['status' => $to->value])
        ->assertSessionHasErrors('status');

    expect($batch->refresh()->status)->toBe($from);
})->with([
    'draft to closed' => [BatchStatus::Draft, BatchStatus::Closed],
    'draft to completed' => [BatchStatus::Draft, BatchStatus::Completed],
    'open back to draft' => [BatchStatus::Open, BatchStatus::Draft],
    'open to fulfilling' => [BatchStatus::Open, BatchStatus::Fulfilling],
    'closed back to open' => [BatchStatus::Closed, BatchStatus::Open],
    'fulfilling to cancelled' => [BatchStatus::Fulfilling, BatchStatus::Cancelled],
    'completed to open' => [BatchStatus::Completed, BatchStatus::Open],
    'cancelled to open' => [BatchStatus::Cancelled, BatchStatus::Open],
]);

test('an unknown status is rejected', function () {
    $batch = Batch::factory()->for($this->store)->create();

    $this->patch(route('batches.status', $batch), ['status' => 'archived'])
        ->assertSessionHasErrors('status');
});

test('a batch opens only with products and a future closing time', function () {
    $batch = Batch::factory()->for($this->store)->create();

    $this->patch(route('batches.status', $batch), ['status' => 'open'])
        ->assertSessionHasErrors(['status' => 'Add at least one product before opening the batch.']);

    Product::factory()->for($batch)->create();
    $batch->update(['closes_at' => now()->subMinute()]);

    $this->patch(route('batches.status', $batch), ['status' => 'open'])
        ->assertSessionHasErrors(['status' => 'Set a closing time in the future before opening the batch.']);

    expect($batch->refresh()->status)->toBe(BatchStatus::Draft);
});

test('a batch opens only when buyers have a way to pay', function () {
    $batch = Batch::factory()->for($this->store)->has(Product::factory())->create();

    $this->patch(route('batches.status', $batch), ['status' => 'open'])
        ->assertSessionHasErrors(['status' => 'Add a payment account before opening the batch, so buyers know where to pay.']);

    expect($batch->refresh()->status)->toBe(BatchStatus::Draft);

    PaymentMethod::factory()->for($this->store)->create();

    $this->patch(route('batches.status', $batch), ['status' => 'open'])
        ->assertSessionHasNoErrors();

    expect($batch->refresh()->status)->toBe(BatchStatus::Open);
});

test('a seller can cancel a batch before fulfilment', function () {
    $batch = Batch::factory()->for($this->store)->closed()->create();

    $this->patch(route('batches.status', $batch), ['status' => 'cancelled'])
        ->assertSessionHasNoErrors();

    expect($batch->refresh()->status)->toBe(BatchStatus::Cancelled);
});

test('an open batch past its closing time shows as closed on the seller pages', function () {
    $batch = Batch::factory()->for($this->store)->open()->create(['opens_at' => now()->subDays(2), 'closes_at' => now()->subMinutes(5)]);

    $this->get(route('batches.index'))
        ->assertSeeTextInOrder([$batch->title, 'Closed'])
        ->assertDontSeeText('Open')
        ->assertDontSeeText('Closes');

    $this->get(route('dashboard'))
        ->assertSeeTextInOrder([$batch->title, 'Closed'])
        ->assertDontSeeText('Closes');

    $this->get(route('batches.orders.index', $batch))->assertSeeTextInOrder([$batch->title, 'Closed']);
    $this->get(route('batches.recap', $batch))->assertSeeTextInOrder([$batch->title, 'Closed']);

    $this->get(route('batches.show', $batch))
        ->assertSeeText('Its closing time has passed, so buyers can no longer order.')
        ->assertSeeText('Start fulfilment')
        ->assertDontSeeText('Close orders');
});

test('an open batch past its closing time can start fulfilment before the closing job runs', function () {
    $batch = Batch::factory()->for($this->store)->open()->has(Product::factory())->create(['opens_at' => now()->subDays(2), 'closes_at' => now()->subMinutes(5)]);

    $this->patch(route('batches.status', $batch), ['status' => 'fulfilling'])
        ->assertSessionHasNoErrors();

    expect($batch->refresh()->status)->toBe(BatchStatus::Fulfilling);
});

test('the batch list shows a closing date only for draft and open batches', function () {
    $open = Batch::factory()->for($this->store)->open()->create(['closes_at' => now()->addWeek()]);
    $draft = Batch::factory()->for($this->store)->create(['opens_at' => now()->subWeek(), 'closes_at' => now()->subDay()]);
    $cancelled = Batch::factory()->for($this->store)->create(['status' => BatchStatus::Cancelled, 'closes_at' => now()->addDays(3)]);

    $this->get(route('batches.index'))
        ->assertSeeText('Closes '.datetime_wib($open->closes_at))
        ->assertSeeText('Closing time passed on '.datetime_wib($draft->closes_at))
        ->assertDontSeeText(datetime_wib($cancelled->closes_at));
});

test('a mistyped year is refused before it reaches the database', function () {
    $this->post(route('batches.store'), batchForm([
        'opens_at' => '0202-11-25T10:00',
        'closes_at' => '2062-12-01T10:00',
    ]))->assertSessionHasErrors([
        'opens_at' => 'Check the year of the opening time.',
        'closes_at' => 'Check the year of the closing time.',
    ]);

    $this->post(route('batches.store'), batchForm([
        'opens_at' => '2037-12-01T10:00',
        'closes_at' => '2037-12-31T23:59',
    ]))->assertSessionHasNoErrors();

    expect(Batch::count())->toBe(1);
});

test('the batches page offers a status filter only when statuses differ', function () {
    Batch::factory()->for($this->store)->count(2)->create();

    $this->get(route('batches.index'))->assertDontSee('Filter by status');

    Batch::factory()->for($this->store)->open()->create();

    $this->get(route('batches.index'))
        ->assertSee('Filter by status')
        ->assertSeeInOrder(['All', '3', 'Draft', '2', 'Open', '1'])
        ->assertDontSee("status = 'closed'", false);
});

test('the batch form has a down payment example', function () {
    $this->get(route('batches.create'))
        ->assertOk()
        ->assertSee('buyers pay :now now', false);
});

test('the file field on the store page can preview the chosen file', function () {
    $this->get(route('store.edit'))
        ->assertOk()
        ->assertSee('Preview of the chosen image')
        ->assertSee('URL.revokeObjectURL', false);
});

test('a batch past its closing time stays closed when it gets a new closing time, with or without the hourly job', function (bool $jobRan) {
    $batch = Batch::factory()->open()->for($this->store)->has(Product::factory())->create(['closes_at' => now()->subHour()]);

    if ($jobRan) {
        $this->artisan('batches:close');
    }

    $this->put(route('batches.update', $batch), [
        'title' => $batch->title, 'slug' => $batch->slug, 'dp_type' => 'none',
        'opens_at' => now()->subDay()->format('Y-m-d\TH:i'), 'closes_at' => now()->addDay()->format('Y-m-d\TH:i'),
    ])->assertSessionHasNoErrors();

    expect($batch->refresh()->status)->toBe(BatchStatus::Closed)
        ->and($batch->isAcceptingOrders())->toBeFalse();
})->with([[true], [false]]);
