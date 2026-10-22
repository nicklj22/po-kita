<?php

use App\Models\Batch;
use Carbon\CarbonImmutable;
use Illuminate\Database\LazyLoadingViolationException;

test('datetime_wib prints the WIB clock time for a time in another zone', function () {
    expect(datetime_wib(CarbonImmutable::parse('2026-10-24 02:30', 'UTC')))->toBe('24 Oct 2026, 09:30 WIB')
        ->and(datetime_wib(CarbonImmutable::parse('2026-10-24 09:30')))->toBe('24 Oct 2026, 09:30 WIB');
});

test('loading a relation inside a loop throws outside production', function () {
    Batch::factory()->count(2)->create();

    expect(fn () => Batch::all()->each(fn (Batch $batch) => $batch->store))
        ->toThrow(LazyLoadingViolationException::class);
});
