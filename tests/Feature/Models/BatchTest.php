<?php

use App\Enums\BatchStatus;
use App\Enums\DpType;
use App\Models\Batch;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Validation\ValidationException;

test('an open batch accepts orders between its open and close times', function () {
    $batch = Batch::factory()->open()->create();

    expect($batch->isAcceptingOrders())->toBeTrue();
});

test('a batch stops accepting orders at its close time', function () {
    $batch = Batch::factory()->open()->create(['closes_at' => now()->addHour()]);

    $this->travelTo($batch->closes_at);

    expect($batch->isAcceptingOrders())->toBeFalse();
});

test('a batch does not accept orders before its open time', function () {
    $batch = Batch::factory()->open()->create(['opens_at' => now()->addHour()]);

    expect($batch->isAcceptingOrders())->toBeFalse();
});

test('only an open batch accepts orders', function (BatchStatus $status) {
    $batch = Batch::factory()->create(['status' => $status]);

    expect($batch->isAcceptingOrders())->toBeFalse();
})->with([BatchStatus::Draft, BatchStatus::Closed, BatchStatus::Fulfilling, BatchStatus::Completed, BatchStatus::Cancelled]);

test('a suspended seller\'s batch does not accept orders', function () {
    $store = Store::factory()->for(User::factory()->suspended())->create();
    $batch = Batch::factory()->for($store)->open()->create();

    expect($batch->isAcceptingOrders())->toBeFalse();
});

test('the down payment follows the batch setting', function (DpType $type, int $value, int $subtotal, int $expected) {
    $batch = Batch::factory()->make(['dp_type' => $type, 'dp_value' => $value]);

    expect($batch->dpAmountFor($subtotal))->toBe($expected);
})->with([
    'no down payment' => [DpType::None, 0, 150000, 0],
    'percentage' => [DpType::Percent, 50, 150000, 75000],
    'percentage rounds up to whole rupiah' => [DpType::Percent, 30, 99999, 30000],
    'percentage never exceeds the subtotal' => [DpType::Percent, 150, 100000, 100000],
    'fixed amount' => [DpType::Fixed, 25000, 150000, 25000],
    'fixed amount never exceeds the subtotal' => [DpType::Fixed, 25000, 20000, 20000],
]);

test('a batch moves through its lifecycle one step at a time', function () {
    $batch = Batch::factory()->has(Product::factory())->create();
    PaymentMethod::factory()->for($batch->store)->create();

    foreach ([BatchStatus::Open, BatchStatus::Closed, BatchStatus::Fulfilling, BatchStatus::Completed] as $status) {
        $batch->updateStatus($status);

        expect($batch->refresh()->status)->toBe($status);
    }
});

test('a batch can be cancelled until fulfilment starts', function (BatchStatus $from) {
    $batch = Batch::factory()->create(['status' => $from]);

    $batch->updateStatus(BatchStatus::Cancelled);

    expect($batch->refresh()->status)->toBe(BatchStatus::Cancelled);
})->with([BatchStatus::Draft, BatchStatus::Open, BatchStatus::Closed]);

test('a stale copy cannot overwrite a status the seller changed', function () {
    $batch = Batch::factory()->open()->create(['closes_at' => now()->subMinute()]);
    $loadedByTheClosingJob = Batch::findOrFail($batch->id);

    $batch->updateStatus(BatchStatus::Cancelled);

    expect(fn () => $loadedByTheClosingJob->updateStatus(BatchStatus::Closed))
        ->toThrow(ValidationException::class, 'A batch that is cancelled cannot be changed to closed.');

    expect($batch->fresh()->status)->toBe(BatchStatus::Cancelled)
        ->and($loadedByTheClosingJob->status)->toBe(BatchStatus::Cancelled);
});
