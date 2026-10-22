<?php

namespace Database\Seeders;

use App\Enums\BatchStatus;
use App\Enums\DpType;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentMethodType;
use App\Enums\PaymentType;
use App\Enums\ReportStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Report;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    private const ADDRESSES = [
        'Jl. Dago No. 112, Coblong, Bandung 40135',
        'Jl. Kaliurang Km 5 No. 23, Sleman, Yogyakarta 55281',
        'Jl. Margonda Raya No. 45, Beji, Depok 16424',
        'Jl. Raya Darmo No. 8, Wonokromo, Surabaya 60241',
        'Jl. Gatot Subroto No. 17, Denpasar, Bali 80236',
    ];

    private User $seller;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (User::query()->exists()) {
            return;
        }

        if (app()->isProduction() && config('app.demo_password') === 'password') {
            throw new RuntimeException('Set DEMO_PASSWORD before seeding a live server, so the demo accounts do not use "password".');
        }

        // The demo orders go through the order methods, which email buyers; seeding sends nothing.
        Notification::fake();

        User::factory()->admin()->create([
            'name' => 'PO-Kita Admin',
            'email' => 'admin@pokita.test',
            'password' => config('app.demo_password'),
        ]);

        $this->seller = User::factory()->create([
            'name' => 'Demo Seller',
            'email' => 'seller@pokita.test',
            'password' => config('app.demo_password'),
        ]);

        $store = $this->seedStore();
        $this->seedOpenBatch($store);
        $this->seedClosingSoonBatch($store);
        $fulfilling = $this->seedFulfillingBatch($store);
        $this->seedReports($store, $fulfilling);
        $this->seedOtherBatches($store);
    }

    private function seedStore(): Store
    {
        $store = Store::factory()->verified()->for($this->seller)->create([
            'name' => 'Jastip Demo',
            'slug' => 'jastip-demo',
            'logo_path' => $this->copyImage('jastip-demo-logo.png', 'logos/jastip-demo.png'),
        ]);

        $store->paymentMethods()->createMany([
            ['type' => PaymentMethodType::Bank, 'provider' => 'BCA', 'account_name' => 'Demo Seller', 'account_number' => '1234567890'],
            ['type' => PaymentMethodType::Ewallet, 'provider' => 'GoPay', 'account_name' => 'Demo Seller', 'account_number' => '081234567890'],
            ['type' => PaymentMethodType::Qris, 'provider' => 'QRIS', 'account_name' => 'Jastip Demo', 'qris_image_path' => $this->copyImage('qris-placeholder.png', 'qris/jastip-demo.png')],
        ]);

        return $store;
    }

    private function seedOpenBatch(Store $store): void
    {
        $batch = Batch::factory()->for($store)->open()->create([
            'title' => 'PO Snack Jepang November',
            'slug' => 'po-snack-jepang-november',
            'opens_at' => now()->subDays(2),
            'closes_at' => now()->addDays(14),
            'dp_type' => DpType::Percent,
            'dp_value' => 50,
        ]);

        $banana = $this->product($batch, 'Tokyo Banana (isi 8)', 185000, 20, 'tokyo-banana.jpg');
        $kitkat = $this->product($batch, 'Kit Kat Jepang', 95000, 30, 'kitkat-jepang.jpg');
        $royce = $this->product($batch, 'Royce Nama Chocolate', 250000, null, 'royce-nama-chocolate.jpg');

        $matcha = $kitkat->variants()->create(['name' => 'Matcha']);
        $kitkat->variants()->create(['name' => 'Stroberi']);
        $sake = $kitkat->variants()->create(['name' => 'Sake', 'extra_price' => 10000]);

        $ayu = $this->placeOrder($batch, 'Ayu Lestari', [['product' => $banana, 'qty' => 2]]);
        $this->attempt($ayu, PaymentType::Dp, PaymentChannel::Manual, PaymentAttemptStatus::Pending, withProof: true);

        $budi = $this->placeOrder($batch, 'Budi Santoso', [
            ['product' => $kitkat, 'variant' => $matcha, 'qty' => 3],
            ['product' => $royce, 'qty' => 1],
        ]);
        $this->pay($budi, PaymentType::Dp, PaymentChannel::Midtrans);

        $citra = $this->placeOrder($batch, 'Citra Dewi', [['product' => $kitkat, 'variant' => $sake, 'qty' => 2]]);
        $this->pay($citra, PaymentType::Dp, PaymentChannel::Manual);
    }

    /**
     * Closes ten minutes after seeding, to show automatic closing.
     */
    private function seedClosingSoonBatch(Store $store): void
    {
        $batch = Batch::factory()->for($store)->open()->create([
            'title' => 'PO Kaos Angkatan 2026',
            'slug' => 'po-kaos-angkatan-2026',
            'opens_at' => now()->subDays(3),
            'closes_at' => now()->addMinutes(10),
        ]);

        $shirt = $this->product($batch, 'Kaos Angkatan', 85000, 50, 'kaos-angkatan.jpg');
        $sizes = [];
        foreach (['S' => 0, 'M' => 0, 'L' => 0, 'XL' => 5000, 'XXL' => 10000] as $size => $extra) {
            $sizes[$size] = $shirt->variants()->create(['name' => $size, 'extra_price' => $extra]);
        }

        $dimas = $this->placeOrder($batch, 'Dimas Pratama', [['product' => $shirt, 'variant' => $sizes['M'], 'qty' => 2]]);
        $this->pay($dimas, PaymentType::Full, PaymentChannel::Midtrans);

        $eka = $this->placeOrder($batch, 'Eka Putri', [['product' => $shirt, 'variant' => $sizes['XL'], 'qty' => 1]]);
        $this->attempt($eka, PaymentType::Full, PaymentChannel::Manual, PaymentAttemptStatus::Pending, withProof: true);
    }

    /**
     * Its orders cover every fulfilment status and every payment status except Expired.
     */
    private function seedFulfillingBatch(Store $store): Batch
    {
        $batch = Batch::factory()->for($store)->create([
            'title' => 'PO Totebag Kanvas Oktober',
            'slug' => 'po-totebag-kanvas-oktober',
            'status' => BatchStatus::Fulfilling,
            'opens_at' => now()->subDays(20),
            'closes_at' => now()->subDays(5),
            'dp_type' => DpType::Fixed,
            'dp_value' => 25000,
        ]);

        $plain = $this->product($batch, 'Totebag Kanvas Polos', 65000, 40, 'totebag-polos.jpg');
        $black = $plain->variants()->create(['name' => 'Hitam']);
        $cream = $plain->variants()->create(['name' => 'Krem']);
        $printed = $this->product($batch, 'Totebag Kanvas Sablon', 80000, 30, 'totebag-sablon.jpg');

        $order = $this->placeOrder($batch, 'Fajar Nugroho', [['product' => $plain, 'variant' => $black, 'qty' => 1]]);
        $this->attempt($order, PaymentType::Dp, PaymentChannel::Manual, PaymentAttemptStatus::Pending, withProof: true);

        $order = $this->placeOrder($batch, 'Gita Maharani', [['product' => $printed, 'qty' => 2]]);
        $this->attempt($order, PaymentType::Dp, PaymentChannel::Manual, PaymentAttemptStatus::Rejected, withProof: true);

        $order = $this->placeOrder($batch, 'Hendra Wijaya', [['product' => $plain, 'variant' => $cream, 'qty' => 2]]);
        $this->pay($order, PaymentType::Dp, PaymentChannel::Manual);
        $this->advance($order, FulfillmentStatus::Processing);

        $order = $this->placeOrder($batch, 'Intan Permata', [['product' => $printed, 'qty' => 1]]);
        $this->attempt($order, PaymentType::Dp, PaymentChannel::Midtrans, PaymentAttemptStatus::Failed);
        $this->pay($order, PaymentType::Dp, PaymentChannel::Midtrans);
        $this->advance($order, FulfillmentStatus::Processing, FulfillmentStatus::Ready);

        $order = $this->placeOrder($batch, 'Joko Susilo', [['product' => $plain, 'variant' => $black, 'qty' => 3]]);
        $this->pay($order, PaymentType::Dp, PaymentChannel::Manual);
        $this->advance($order, FulfillmentStatus::Processing, FulfillmentStatus::Ready);
        $this->pay($order, PaymentType::Final, PaymentChannel::Midtrans);

        $order = $this->placeOrder($batch, 'Kirana Ayu', [['product' => $printed, 'qty' => 1], ['product' => $plain, 'variant' => $cream, 'qty' => 1]]);
        $this->pay($order, PaymentType::Dp, PaymentChannel::Midtrans);
        $this->advance($order, FulfillmentStatus::Processing, FulfillmentStatus::Ready);
        $this->pay($order, PaymentType::Final, PaymentChannel::Manual);
        $order->update(['tracking_number' => 'DEMO-JNE-0001']);
        $this->advance($order, FulfillmentStatus::Shipped);

        $order = $this->placeOrder($batch, 'Lukman Hakim', [['product' => $printed, 'qty' => 2]]);
        $this->pay($order, PaymentType::Dp, PaymentChannel::Manual);
        $this->advance($order, FulfillmentStatus::Processing, FulfillmentStatus::Ready);
        $this->pay($order, PaymentType::Final, PaymentChannel::Manual);
        $order->update(['tracking_number' => 'DEMO-JNE-0002']);
        $this->advance($order, FulfillmentStatus::Shipped, FulfillmentStatus::Completed);

        $order = $this->placeOrder($batch, 'Maya Sari', [['product' => $plain, 'variant' => $black, 'qty' => 1]]);
        $this->pay($order, PaymentType::Dp, PaymentChannel::Manual);
        $this->advance($order, FulfillmentStatus::Cancelled);
        $order->markRefunded();

        $order = $this->placeOrder($batch, 'Nanda Putra', [['product' => $printed, 'qty' => 1]]);
        $this->advance($order, FulfillmentStatus::Cancelled);

        return $batch;
    }

    /**
     * The unverified store gives the sample reports and the admin's verify action a target.
     */
    private function seedReports(Store $store, Batch $batch): void
    {
        $suspicious = Store::factory()
            ->for(User::factory()->state([
                'name' => 'Rina Wulandari',
                'email' => 'newseller@pokita.test',
                'password' => config('app.demo_password'),
            ]))
            ->create(['name' => 'Sepatu Murah Banget', 'slug' => 'sepatu-murah-banget']);

        $shoes = Batch::factory()->for($suspicious)->open()->create([
            'title' => 'PO Sepatu Lari Diskon 90%',
            'slug' => 'po-sepatu-lari-diskon-90',
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addDays(3),
        ]);
        $this->product($shoes, 'Sepatu Lari', 99000, 100, 'sepatu-lari.jpg');

        Report::factory()->for($suspicious)->for($shoes)->create([
            'reporter_contact' => 'ayu@example.com',
            'reason' => 'Harga terlalu murah untuk sepatu bermerek, curiga penipuan.',
        ]);

        Report::factory()->for($suspicious)->create([
            'reporter_contact' => '6281298765432',
            'reason' => 'Penjual minta transfer ke rekening pribadi lewat chat.',
            'status' => ReportStatus::Reviewed,
        ]);

        Report::factory()->for($store)->for($batch)->create([
            'reporter_contact' => 'budi@example.com',
            'reason' => 'Pesanan sudah lunas tapi belum ada kabar pengiriman.',
            'status' => ReportStatus::ActedOn,
        ]);
    }

    /**
     * One batch in each status the batches above do not cover. Seeded last, so the IDs above stay the same.
     */
    private function seedOtherBatches(Store $store): void
    {
        $draft = Batch::factory()->for($store)->create([
            'title' => 'PO Royce Desember',
            'slug' => 'po-royce-desember',
            'status' => BatchStatus::Draft,
            'opens_at' => now()->addDays(7),
            'closes_at' => now()->addDays(21),
        ]);
        $this->product($draft, 'Royce Nama Chocolate', 250000, 40, 'royce-nama-chocolate.jpg');

        $closed = Batch::factory()->for($store)->create([
            'title' => 'PO Kit Kat Oktober',
            'slug' => 'po-kit-kat-oktober',
            'status' => BatchStatus::Closed,
            'opens_at' => now()->subDays(10),
            'closes_at' => now()->subDay(),
        ]);
        $kitkat = $this->product($closed, 'Kit Kat Jepang', 95000, 20, 'kitkat-jepang.jpg');
        $this->pay($this->placeOrder($closed, 'Nur Aisyah', [['product' => $kitkat, 'qty' => 2]]), PaymentType::Full, PaymentChannel::Manual);
        $this->pay($this->placeOrder($closed, 'Oki Setiawan', [['product' => $kitkat, 'qty' => 1]]), PaymentType::Full, PaymentChannel::Midtrans);

        $completed = Batch::factory()->for($store)->create([
            'title' => 'PO Tokyo Banana September',
            'slug' => 'po-tokyo-banana-september',
            'status' => BatchStatus::Completed,
            'opens_at' => now()->subDays(50),
            'closes_at' => now()->subDays(40),
        ]);
        $banana = $this->product($completed, 'Tokyo Banana (isi 8)', 185000, 15, 'tokyo-banana.jpg');
        foreach (['Putri Anggraini' => 1, 'Rizky Ramadhan' => 2] as $name => $qty) {
            $order = $this->placeOrder($completed, $name, [['product' => $banana, 'qty' => $qty]]);
            $this->pay($order, PaymentType::Full, PaymentChannel::Manual);
            $this->advance($order, FulfillmentStatus::Processing, FulfillmentStatus::Ready, FulfillmentStatus::Shipped, FulfillmentStatus::Completed);
        }

        $cancelled = Batch::factory()->for($store)->create([
            'title' => 'PO Kaos Lengan Panjang',
            'slug' => 'po-kaos-lengan-panjang',
            'status' => BatchStatus::Cancelled,
            'opens_at' => now()->subDays(6),
            'closes_at' => now()->addDays(8),
        ]);
        $this->product($cancelled, 'Kaos Lengan Panjang', 120000, 30, 'kaos-angkatan.jpg');
    }

    private function product(Batch $batch, string $name, int $price, ?int $quota, string $image): Product
    {
        return Product::factory()->for($batch)->create([
            'name' => $name,
            'price' => $price,
            'quota' => $quota,
            'image_path' => $this->copyImage($image, "products/{$batch->slug}-{$image}"),
        ]);
    }

    /**
     * Copies item names and prices the way checkout does.
     *
     * @param  list<array{product: Product, qty: int, variant?: ProductVariant}>  $lines
     */
    private function placeOrder(Batch $batch, string $customerName, array $lines): Order
    {
        $items = collect($lines)->map(function (array $line) {
            $variant = $line['variant'] ?? null;

            return [
                'product_id' => $line['product']->id,
                'variant_id' => $variant?->id,
                'item_name' => $variant ? "{$line['product']->name} ({$variant->name})" : $line['product']->name,
                'unit_price' => $line['product']->price + ($variant->extra_price ?? 0),
                'qty' => $line['qty'],
            ];
        });

        $subtotal = $items->sum(fn (array $item) => $item['unit_price'] * $item['qty']);

        $order = Order::factory()->for($batch)->create([
            'customer_name' => $customerName,
            'customer_whatsapp' => fake()->unique()->numerify('62812########'),
            'customer_email' => Str::lower(Str::before($customerName, ' ')).'@example.com',
            'shipping_address' => fake()->randomElement(self::ADDRESSES),
            'subtotal' => $subtotal,
            'dp_amount' => $batch->dpAmountFor($subtotal),
        ]);

        $order->items()->forceCreateMany($items->all());

        return $order;
    }

    /**
     * An attempt that is not paid: pending, failed, or rejected.
     */
    private function attempt(Order $order, PaymentType $type, PaymentChannel $method, PaymentAttemptStatus $status, bool $withProof = false): Payment
    {
        $number = $order->payments()->where('type', $type)->count() + 1;
        $amount = $type === PaymentType::Dp ? $order->dp_amount : $order->amountDue();

        return Payment::factory()->for($order)->create([
            'type' => $type,
            'method' => $method,
            'amount' => $amount,
            'status' => $status,
            'gateway_order_id' => $method === PaymentChannel::Midtrans
                ? 'POK-'.$order->code.'-'.Str::upper($type->value).'-'.$number
                : null,
            'proof_path' => $withProof
                ? $this->copyImage('transfer-proof.jpg', 'proofs/demo-'.Str::slug($order->customer_name)."-{$type->value}-{$number}.jpg", 'private')
                : null,
            'rejection_reason' => $status === PaymentAttemptStatus::Rejected
                ? 'Bukti transfer buram, mohon unggah ulang.'
                : null,
            'verified_by' => $status === PaymentAttemptStatus::Rejected ? $this->seller->id : null,
        ]);
    }

    private function pay(Order $order, PaymentType $type, PaymentChannel $method): void
    {
        $payment = $this->attempt($order, $type, $method, PaymentAttemptStatus::Pending, withProof: $method === PaymentChannel::Manual);

        $payment->verified_by = $method === PaymentChannel::Manual ? $this->seller->id : null;

        $order->recordPayment($payment);
    }

    private function advance(Order $order, FulfillmentStatus ...$statuses): void
    {
        foreach ($statuses as $status) {
            $order->updateFulfillmentStatus($status);
        }
    }

    private function copyImage(string $file, string $path, string $disk = 'public'): string
    {
        Storage::disk($disk)->put($path, File::get(database_path("seeders/images/{$file}")));

        return $path;
    }
}
