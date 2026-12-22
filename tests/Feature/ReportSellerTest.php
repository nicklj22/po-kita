<?php

use App\Enums\ReportStatus;
use App\Models\Batch;
use App\Models\Report;
use App\Models\Store;
use App\Models\User;

beforeEach(function () {
    $this->store = Store::factory()->create(['name' => 'Titip Rara', 'slug' => 'titip-rara']);
    $this->batch = Batch::factory()->for($this->store)->open()->create(['title' => 'PO Snack', 'slug' => 'po-snack']);

    $this->report = fn (array $input = []) => $this->from(route('stores.report', $this->store))->post(route('stores.report', $this->store), [
        'reason' => 'Sudah transfer tapi penjual tidak membalas.',
        'reporter_contact' => '081234567890',
        ...$input,
    ]);
});

test('a buyer reports a PO, and it reaches the admin', function () {
    $this->get(route('batches.public', $this->batch))->assertSee(route('stores.report', ['store' => $this->store, 'batch' => 'po-snack']));
    $this->get(route('stores.report', ['store' => $this->store, 'batch' => 'po-snack']))->assertOk()->assertSee(['Report PO Snack', 'What happened?']);

    ($this->report)(['batch' => 'po-snack', 'status' => 'acted_on'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('stores.report', ['store' => $this->store, 'batch' => 'po-snack']));

    $this->get(route('stores.report', ['store' => $this->store, 'batch' => 'po-snack']))->assertSee(['Report sent', 'Back to the PO'])->assertDontSee('Send report');

    expect(Report::sole())
        ->store_id->toBe($this->store->id)
        ->batch_id->toBe($this->batch->id)
        ->reporter_contact->toBe('081234567890')
        ->status->toBe(ReportStatus::Open);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.reports.index'))
        ->assertOk()->assertSee(['Titip Rara', 'PO Snack', 'Sudah transfer tapi penjual tidak membalas.']);
});

test('a store can be reported without a PO, also while its seller is suspended', function () {
    $this->store->user->forceFill(['suspended_at' => now()])->save();

    $this->get(route('stores.public', $this->store))->assertSee(route('stores.report', $this->store));
    $this->get(route('stores.report', $this->store))->assertOk()->assertSee('Report Titip Rara');
    ($this->report)()->assertRedirect(route('stores.report', $this->store));

    expect(Report::sole()->batch_id)->toBeNull();
});

test('a draft or another store\'s PO is left out of the report', function (string $slug) {
    Batch::factory()->for($this->store)->create(['title' => 'Rahasia', 'slug' => 'draft-po']);
    Batch::factory()->open()->create(['title' => 'Punya orang', 'slug' => 'other-po']);

    $this->get(route('stores.report', ['store' => $this->store, 'batch' => $slug]))->assertOk()->assertDontSee(['Rahasia', 'Punya orang']);
    ($this->report)(['batch' => $slug])->assertSessionHasNoErrors();

    expect(Report::sole()->batch_id)->toBeNull();
})->with(['draft-po', 'other-po']);

test('a report needs a reason and a contact', function () {
    ($this->report)(['reason' => 'jelek', 'reporter_contact' => ''])->assertSessionHasErrors(['reason', 'reporter_contact']);
    ($this->report)(['reason' => str_repeat('a', 256)])->assertSessionHasErrors('reason');

    expect(Report::count())->toBe(0);
});

test('one network can send ten reports an hour', function () {
    foreach (range(1, 10) as $ignored) {
        ($this->report)()->assertSessionHasNoErrors();
    }

    ($this->report)()->assertSessionHasErrors(['reason' => 'Too many reports from this network. Try again in an hour.'])->assertSessionHasInput('reporter_contact');
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);
    ($this->report)()->assertSessionHasNoErrors();

    expect(Report::count())->toBe(11);
});
