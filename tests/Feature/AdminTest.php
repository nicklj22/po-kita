<?php

use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReportStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Report;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

test('only admins reach admin pages', function () {
    $store = Store::factory()->create();
    $report = Report::factory()->for($store)->create();

    $requests = [
        ['get', route('admin.dashboard'), []],
        ['get', route('admin.sellers.index'), []],
        ['put', route('admin.sellers.suspend', $store->user), []],
        ['delete', route('admin.sellers.unsuspend', $store->user), []],
        ['put', route('admin.sellers.verify', $store->user), []],
        ['delete', route('admin.sellers.unverify', $store->user), []],
        ['get', route('admin.reports.index'), []],
        ['patch', route('admin.reports.update', $report), ['status' => 'acted_on']],
    ];

    foreach ($requests as [$method, $url, $data]) {
        $this->{$method}($url, $data)->assertRedirect(route('login'));
    }

    $this->actingAs($store->user);

    foreach ($requests as [$method, $url, $data]) {
        $this->{$method}($url, $data)->assertForbidden();
    }

    expect($store->user->fresh()->suspended_at)->toBeNull()
        ->and($store->fresh()->verified_at)->toBeNull()
        ->and($report->fresh()->status)->toBe(ReportStatus::Open);
});

test('suspending a seller stops their batches taking orders until they are unsuspended', function () {
    $batch = Batch::factory()->open()->create();
    $product = Product::factory()->for($batch)->create(['name' => 'Kitkat Matcha']);
    $seller = $batch->store->user;
    $order = [
        'items' => [['product_id' => $product->id, 'qty' => 1]],
        'customer_name' => 'Siti Aminah',
        'customer_whatsapp' => '081234567890',
        'shipping_address' => 'Jl. Mawar No. 5, Bandung',
    ];

    $this->actingAs($this->admin)
        ->from(route('admin.sellers.index'))
        ->put(route('admin.sellers.suspend', $seller))
        ->assertRedirect(route('admin.sellers.index'))
        ->assertSessionHas('status', "{$seller->name} is suspended. Their batches no longer take orders or payments.");

    expect($seller->fresh()->suspended_at)->not->toBeNull()
        ->and($batch->fresh()->isAcceptingOrders())->toBeFalse();

    $this->get(route('batches.public', $batch))->assertSee('This store is not taking orders right now.');
    $this->post(route('checkout.store', $batch), $order)->assertSessionHasErrors('order');
    expect(Order::count())->toBe(0);

    $this->actingAs($seller->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();

    $this->actingAs($this->admin)->delete(route('admin.sellers.unsuspend', $seller))->assertSessionHas('status');

    expect($seller->fresh()->suspended_at)->toBeNull()
        ->and($batch->fresh()->isAcceptingOrders())->toBeTrue();

    $this->post(route('checkout.store', $batch), $order)->assertSessionHasNoErrors();
    expect(Order::count())->toBe(1);
});

test('suspending twice keeps the first suspension time', function () {
    $seller = User::factory()->create(['suspended_at' => now()->subDays(3)]);

    $this->actingAs($this->admin)->put(route('admin.sellers.suspend', $seller));

    expect($seller->fresh()->suspended_at->isSameDay(now()->subDays(3)))->toBeTrue();
});

test('verifying a store shows the Verified badge on its pages until it is removed', function () {
    $store = Store::factory()->create(['name' => 'Jastip Demo']);

    $this->get(route('stores.public', $store))->assertDontSee('Verified');

    $this->actingAs($this->admin)
        ->put(route('admin.sellers.verify', $store->user))
        ->assertSessionHas('status', 'Jastip Demo now shows the Verified badge.');

    expect($store->fresh()->verified_at)->not->toBeNull();
    $this->get(route('stores.public', $store))->assertSee('Verified');

    $store->forceFill(['verified_at' => now()->subDays(3)])->save();
    $this->put(route('admin.sellers.verify', $store->user));
    expect($store->fresh()->verified_at->isSameDay(now()->subDays(3)))->toBeTrue();

    $this->delete(route('admin.sellers.unverify', $store->user))
        ->assertSessionHas('status', 'Jastip Demo no longer shows the Verified badge.');

    expect($store->fresh()->verified_at)->toBeNull();
    $this->get(route('stores.public', $store))->assertDontSee('Verified');
});

test('admins cannot suspend or verify another admin, and a seller without a store cannot be verified', function () {
    $otherAdmin = User::factory()->admin()->create();
    $newSeller = User::factory()->create();

    $this->actingAs($this->admin);

    $this->put(route('admin.sellers.suspend', $otherAdmin))->assertForbidden();
    $this->put(route('admin.sellers.suspend', $this->admin))->assertForbidden();
    $this->put(route('admin.sellers.verify', $otherAdmin))->assertForbidden();
    $this->put(route('admin.sellers.verify', $newSeller))->assertNotFound();

    expect($otherAdmin->fresh()->suspended_at)->toBeNull()
        ->and($this->admin->fresh()->suspended_at)->toBeNull();
});

test('the seller list shows sellers only and searches by name, email, or store', function () {
    $siti = Store::factory()->for(User::factory()->create(['name' => 'Siti Aminah', 'email' => 'siti@mail.com']))->create(['name' => 'Jastip Bandung']);
    $budi = Store::factory()->for(User::factory()->create(['name' => 'Budi Santoso', 'email' => 'budi@mail.com']))->create(['name' => 'Kopi Kita']);
    $rina = User::factory()->create(['name' => 'Rina Wulandari', 'email' => 'rina@mail.com']);

    $this->actingAs($this->admin);

    $listed = fn (array $query = []) => $this->get(route('admin.sellers.index', $query))->assertOk()->viewData('sellers')->modelKeys();

    expect($listed())->toBe([$rina->id, $budi->user_id, $siti->user_id])
        ->and($listed(['search' => 'aminah']))->toBe([$siti->user_id])
        ->and($listed(['search' => 'BUDI@']))->toBe([$budi->user_id])
        ->and($listed(['search' => 'kopi']))->toBe([$budi->user_id])
        ->and($listed(['search' => 'nobody']))->toBe([]);

    $this->get(route('admin.sellers.index'))->assertSee(['Jastip Bandung', 'No store set up yet']);
    $this->get(route('admin.sellers.index', ['search' => 'nobody']))->assertSee('No sellers match “nobody”', false);
});

test('reports move forward from open to reviewed to acted on', function () {
    $report = Report::factory()->for(Store::factory()->create(['name' => 'Sepatu Murah']))->create();

    $this->actingAs($this->admin)->from(route('admin.reports.index'));

    $this->patch(route('admin.reports.update', $report), ['status' => 'reviewed'])
        ->assertRedirect(route('admin.reports.index'))
        ->assertSessionHas('status', 'The report about Sepatu Murah is marked reviewed.');
    expect($report->fresh()->status)->toBe(ReportStatus::Reviewed);

    $this->patch(route('admin.reports.update', $report), ['status' => 'acted_on'])->assertSessionHasNoErrors();
    expect($report->fresh()->status)->toBe(ReportStatus::ActedOn);

    $this->patch(route('admin.reports.update', $report), ['status' => 'reviewed'])
        ->assertSessionHasErrors(['status' => 'A report that is acted on cannot be marked reviewed.']);
    $this->patch(route('admin.reports.update', $report), ['status' => 'open'])->assertSessionHasErrors('status');
    expect($report->fresh()->status)->toBe(ReportStatus::ActedOn);

    $open = Report::factory()->create();
    $this->patch(route('admin.reports.update', $open), ['status' => 'acted_on'])->assertSessionHasNoErrors();
    expect($open->fresh()->status)->toBe(ReportStatus::ActedOn);
});

test('the reports queue shows one status at a time, open first', function () {
    $store = Store::factory()->create(['name' => 'Sepatu Murah']);
    $batch = Batch::factory()->for($store)->open()->create(['title' => 'PO Sepatu Lari']);
    Report::factory()->for($store)->for($batch)->create(['reason' => 'Harga terlalu murah.', 'reporter_contact' => 'ayu@example.com']);
    Report::factory()->for($store)->create(['reason' => 'Minta transfer ke rekening pribadi.', 'status' => ReportStatus::Reviewed]);

    $this->actingAs($this->admin);

    $this->get(route('admin.reports.index'))
        ->assertOk()
        ->assertSee(['Sepatu Murah', 'PO Sepatu Lari', 'Harga terlalu murah.', 'ayu@example.com', 'Mark reviewed', 'Mark acted on'])
        ->assertDontSee('Minta transfer ke rekening pribadi.')
        ->assertViewHas('counts', fn ($counts) => $counts->all() === ['open' => 1, 'reviewed' => 1, 'acted_on' => 0]);

    $this->get(route('admin.reports.index', ['status' => 'reviewed']))
        ->assertSee(['Minta transfer ke rekening pribadi.', 'Mark acted on'])
        ->assertDontSee(['Harga terlalu murah.', 'Mark reviewed']);

    $this->get(route('admin.reports.index', ['status' => 'acted_on']))->assertSee('No acted on reports');
    $this->get(route('admin.reports.index', ['status' => 'anything']))->assertSee('Harga terlalu murah.');
});

test('the admin dashboard shows platform statistics', function () {
    $verified = Store::factory()->verified()->create();
    Store::factory()->for(User::factory()->suspended())->create();
    User::factory()->create();

    foreach (BatchStatus::cases() as $status) {
        Batch::factory()->for($verified)->create(['status' => $status]);
    }

    $order = Order::factory()->for(Batch::factory()->for($verified)->open())->create();
    $refunded = Order::factory()->for($order->batch)->create(['payment_status' => PaymentStatus::Refunded, 'fulfillment_status' => FulfillmentStatus::Cancelled]);
    Payment::factory()->for($order)->create(['amount' => 50000, 'status' => PaymentAttemptStatus::Paid]);
    Payment::factory()->for($refunded)->create(['amount' => 120000, 'status' => PaymentAttemptStatus::Paid]);
    Payment::factory()->for($order)->create(['amount' => 999000, 'status' => PaymentAttemptStatus::Pending]);
    Payment::factory()->for($order)->create(['amount' => 888000, 'status' => PaymentAttemptStatus::Failed]);

    Report::factory()->count(2)->create();
    Report::factory()->create(['status' => ReportStatus::Reviewed]);

    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertViewHas([
            'openReportCount' => 2,
            'sellerCount' => 6,
            'verifiedCount' => 1,
            'suspendedCount' => 1,
            'activeBatchCount' => 4,
            'paymentCount' => 2,
            'paymentTotal' => 170000,
        ])
        ->assertSee(['2 open reports', 'Review reports', '1 verified, 1 suspended', 'Rp 170.000']);
});

test('an admin with no reports sees an empty queue', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.dashboard'))
        ->assertSee(['Nothing waiting', '0 verified, 0 suspended', 'Rp 0'])
        ->assertDontSee('Review reports');
});

test('a suspended store hides its Verified badge until it is unsuspended', function () {
    $store = Store::factory()->create(['verified_at' => now()]);
    $batch = Batch::factory()->open()->for($store)->create();
    Product::factory()->for($batch)->create();
    $order = Order::factory()->for($batch)->create();
    $pages = [route('stores.public', $store), route('batches.public', $batch), URL::signedRoute('orders.track', $order)];

    $store->user->forceFill(['suspended_at' => now()])->save();

    foreach ($pages as $page) {
        $this->get($page)->assertOk()->assertDontSee('Verified');
    }

    $store->user->forceFill(['suspended_at' => null])->save();

    foreach ($pages as $page) {
        $this->get($page)->assertSee('Verified');
    }

    $this->withSession(["carts.{$batch->id}" => [['product_id' => $batch->products()->value('id'), 'variant_id' => null, 'qty' => 1]]])
        ->get(route('checkout.create', $batch))
        ->assertSee('Verified');
});
