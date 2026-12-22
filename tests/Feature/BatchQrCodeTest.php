<?php

use App\Models\Batch;
use App\Models\Store;

test('a seller downloads the QR code of the order link as a PNG', function () {
    $batch = Batch::factory()->create(['slug' => 'po-snack']);
    $this->actingAs($batch->store->user);

    $this->get(route('batches.show', $batch))
        ->assertSee(['src="'.route('batches.qr-code', $batch).'"', 'download="po-snack-qr.png"'], false)
        ->assertSee('Download QR code');

    $image = $this->get(route('batches.qr-code', $batch))->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();

    expect(array_slice((array) getimagesizefromstring($image), 0, 2))->toBe([1024, 1024])
        ->and($image)->toBe(qr_png(route('batches.public', $batch)))
        ->and($image)->not->toBe(qr_png(route('batches.show', $batch)));
});

test('another seller cannot open it', function () {
    $this->actingAs(Store::factory()->create()->user)->get(route('batches.qr-code', Batch::factory()->create()))->assertForbidden();
});
