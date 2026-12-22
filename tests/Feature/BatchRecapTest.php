<?php

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\SimpleExcel\SimpleExcelReader;

/**
 * @return array<string, int>
 */
function recapQuantities(Batch $batch): array
{
    return $batch->recap()
        ->flatMap(fn (array $product) => $product['lines']->mapWithKeys(fn (array $line) => [$line['name'] => $line['qty']]))
        ->all();
}

function exportedRows(TestResponse $response): array
{
    return SimpleExcelReader::create($response->baseResponse->getFile()->getPathname())->getRows()->all();
}

test('the recap totals match the seeded orders', function () {
    Storage::fake('public');
    Storage::fake('private');
    $this->seed();

    $totebags = Batch::where('slug', 'po-totebag-kanvas-batch-3')->firstOrFail();
    $snacks = Batch::where('slug', 'po-snack-jepang-batch-7')->firstOrFail();

    // Fajar, Gita, and Nanda have not paid, and Maya's order was cancelled and refunded.
    expect(recapQuantities($totebags))->toBe([
        'Totebag Kanvas Polos (Hitam)' => 3,
        'Totebag Kanvas Polos (Krem)' => 3,
        'Totebag Kanvas Sablon' => 4,
    ]);

    // Ayu's proof is still waiting and Intan has not paid, so their orders are not counted.
    expect(recapQuantities($snacks))->toBe([
        'Tokyo Banana (isi 8)' => 3,
        'Kit Kat Jepang (Matcha)' => 5,
        'Kit Kat Jepang (Sake)' => 2,
        'Kit Kat Jepang (Stroberi)' => 1,
        'Cokelat Praline Jepang (isi 25)' => 2,
    ]);

    $this->actingAs(User::where('email', 'seller@pokita.test')->firstOrFail())
        ->get(route('batches.recap', $totebags))
        ->assertOk()
        ->assertSee('What to buy or make for the 5 orders that have paid their down payment or the full amount.')
        ->assertSee('2 orders waiting for payment are not counted yet.')
        ->assertSeeInOrder(['Totebag Kanvas Polos', '6 pcs', 'Totebag Kanvas Polos (Hitam)', '3', 'Rp 195.000', 'Totebag Kanvas Polos (Krem)', '3', 'Totebag Kanvas Sablon', '4 pcs', 'Rp 320.000', 'Total', '10 pcs', 'Rp 710.000']);
});

test('the recap leaves out unpaid, cancelled, expired, and refunded orders', function () {
    $batch = Batch::factory()->create();
    $product = Product::factory()->for($batch)->create(['name' => 'Royce']);

    $count = function (array $attributes, int $qty) use ($batch, $product) {
        $order = Order::factory()->for($batch)->create($attributes);
        OrderItem::factory()->for($order)->for($product)->create(['item_name' => 'Royce', 'qty' => $qty, 'unit_price' => 250000]);
    };

    $count(['payment_status' => PaymentStatus::Paid], 1);
    $count(['payment_status' => PaymentStatus::DpPaid], 2);
    $count(['payment_status' => PaymentStatus::Unpaid], 4);
    $count(['payment_status' => PaymentStatus::Paid, 'fulfillment_status' => FulfillmentStatus::Cancelled], 8);
    $count(['payment_status' => PaymentStatus::Expired], 16);
    $count(['payment_status' => PaymentStatus::Refunded, 'fulfillment_status' => FulfillmentStatus::Cancelled], 32);

    expect($batch->recap()->sole())
        ->qty->toBe(3)
        ->total->toBe(750000);
});

test('a removed variant keeps its own recap line', function () {
    $batch = Batch::factory()->create();
    $product = Product::factory()->for($batch)->create(['name' => 'Kit Kat']);
    $order = Order::factory()->for($batch)->paid()->create();

    OrderItem::factory()->for($order)->for($product)->create(['variant_id' => null, 'item_name' => 'Kit Kat (Matcha)', 'qty' => 2, 'unit_price' => 95000]);
    OrderItem::factory()->for($order)->for($product)->create(['variant_id' => null, 'item_name' => 'Kit Kat (Sake)', 'qty' => 1, 'unit_price' => 105000]);

    expect(recapQuantities($batch))->toBe(['Kit Kat (Matcha)' => 2, 'Kit Kat (Sake)' => 1])
        ->and($batch->recap()->sole()['total'])->toBe(295000);
});

test('an empty recap says why', function () {
    $batch = Batch::factory()->create();
    Order::factory()->for($batch)->create();

    $this->actingAs($batch->store->user)
        ->get(route('batches.recap', $batch))
        ->assertSee('Nothing to recap yet')
        ->assertSee('1 order waiting for payment is not counted yet.')
        ->assertDontSee('Excel');
});

test('the recap exports to Excel and PDF', function () {
    $batch = Batch::factory()->create(['slug' => 'po-royce']);
    $product = Product::factory()->for($batch)->create(['name' => 'Royce']);
    $order = Order::factory()->for($batch)->paid()->create();
    OrderItem::factory()->for($order)->for($product)->create(['item_name' => 'Royce', 'qty' => 3, 'unit_price' => 250000]);
    $this->actingAs($batch->store->user);

    $excel = $this->get(route('batches.export', ['batch' => $batch, 'report' => 'recap', 'format' => 'xlsx']))
        ->assertOk()
        ->assertDownload('po-royce-recap-'.now()->format('Y-m-d').'.xlsx');

    expect(exportedRows($excel))->toBe([
        ['Product' => 'Royce', 'Item' => 'Royce', 'Quantity' => 3, 'Value (Rp)' => 750000],
    ]);

    $pdf = $this->get(route('batches.export', ['batch' => $batch, 'report' => 'recap', 'format' => 'pdf']))
        ->assertOk()
        ->assertDownload('po-royce-recap-'.now()->format('Y-m-d').'.pdf')
        ->assertHeader('content-type', 'application/pdf');

    expect($pdf->getContent())->toStartWith('%PDF-');
});

test('the order list exports with the page filters', function () {
    $batch = Batch::factory()->create(['slug' => 'po-royce']);
    $paid = Order::factory()->for($batch)->paid()->create(['code' => 'PAID23', 'subtotal' => 250000, 'tracking_number' => 'JNE1']);
    OrderItem::factory()->for($paid)->create(['item_name' => 'Royce', 'qty' => 1]);
    Order::factory()->for($batch)->create(['code' => 'UNPAID']);
    $this->actingAs($batch->store->user);

    $excel = $this->get(route('batches.export', ['batch' => $batch, 'report' => 'orders', 'format' => 'xlsx', 'payment' => 'paid']))
        ->assertOk()
        ->assertDownload('po-royce-orders-'.now()->format('Y-m-d').'.xlsx');

    $rows = exportedRows($excel);

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray([
            'Order' => 'PAID23',
            'Items' => 'Royce x1',
            'Subtotal (Rp)' => 250000,
            'Paid (Rp)' => 250000,
            'Due (Rp)' => 0,
            'Payment' => 'Paid',
            'Fulfilment' => 'Pending',
            'Tracking number' => 'JNE1',
        ]);

    $this->get(route('batches.export', ['batch' => $batch, 'report' => 'orders', 'format' => 'pdf']))
        ->assertOk()
        ->assertDownload('po-royce-orders-'.now()->format('Y-m-d').'.pdf');
});

test('the orders PDF raises a low memory limit and keeps a higher one', function () {
    $batch = Batch::factory()->create();
    Order::factory()->for($batch)->count(51)->create();
    $this->actingAs($batch->store->user);
    $export = fn () => $this->get(route('batches.export', ['batch' => $batch, 'report' => 'orders', 'format' => 'pdf']))->assertOk();
    $original = ini_get('memory_limit');

    try {
        ini_set('memory_limit', '256M');
        $export();
        expect(ini_get('memory_limit'))->toBe('512M');

        ini_set('memory_limit', '1G');
        $export();
        expect(ini_get('memory_limit'))->toBe('1G');

        ini_set('memory_limit', '-1');
        $export();
        expect(ini_get('memory_limit'))->toBe('-1');
    } finally {
        ini_set('memory_limit', (string) $original);
    }
});

test('buyer text that looks like a formula exports as text', function () {
    $batch = Batch::factory()->create();
    Order::factory()->for($batch)->create([
        'customer_name' => '=HYPERLINK("https://evil.test","Open")',
        'shipping_address' => '=1+1',
    ]);
    $this->actingAs($batch->store->user);

    $excel = $this->get(route('batches.export', ['batch' => $batch, 'report' => 'orders', 'format' => 'xlsx']))->assertOk();

    $zip = new ZipArchive;
    $zip->open($excel->baseResponse->getFile()->getPathname());

    // Read the sheet itself: the Excel reader turns any text that starts with "=" back into a formula.
    expect($zip->getFromName('xl/worksheets/sheet1.xml'))
        ->not->toContain('<f>')
        ->toContain('<t>=HYPERLINK(')
        ->toContain('<t>=1+1</t>');
});

test('another seller cannot export a batch', function (string $report, string $format) {
    $batch = Batch::factory()->create();

    $this->actingAs(Store::factory()->create()->user)
        ->get(route('batches.export', ['batch' => $batch, 'report' => $report, 'format' => $format]))
        ->assertForbidden();
})->with([['recap', 'xlsx'], ['recap', 'pdf'], ['orders', 'xlsx'], ['orders', 'pdf']]);

test('unknown export reports and formats are not found', function () {
    $batch = Batch::factory()->create();
    $this->actingAs($batch->store->user);

    $this->get("/batches/{$batch->id}/export/payments.xlsx")->assertNotFound();
    $this->get("/batches/{$batch->id}/export/recap.csv")->assertNotFound();
});

test('a list too long for one PDF asks for a filter or Excel', function () {
    $batch = Batch::factory()->open()->create();
    $this->actingAs($batch->store->user);
    $now = now();
    $rows = collect(range(1, 2001))->map(fn (int $n) => [...Order::factory()->for($batch)->make(['code' => 'N'.$n])->getAttributes(), 'created_at' => $now, 'updated_at' => $now]);
    $rows->chunk(500)->each(fn ($chunk) => Order::insert($chunk->all()));

    $this->from(route('batches.orders.index', $batch))
        ->get(route('batches.export', [$batch, 'orders', 'pdf']))
        ->assertRedirect(route('batches.orders.index', $batch))
        ->assertSessionHasErrors(['export' => 'A PDF holds at most 2000 orders. Filter the list first, or download the Excel file.']);
});
