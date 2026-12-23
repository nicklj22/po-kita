<?php

namespace Database\Seeders;

use App\Enums\BatchStatus;
use App\Enums\DeliveryMethod;
use App\Enums\DpType;
use App\Enums\FulfillmentStatus;
use App\Enums\LoginType;
use App\Enums\OrderEventType;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentMethodType;
use App\Enums\PaymentType;
use App\Enums\ReportStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Report;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use App\Notifications\NewOrder;
use App\Notifications\NewReview;
use App\Notifications\ProofUploaded;
use Carbon\CarbonImmutable;
use GdImage;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    private const CUSTOMERS = [
        'Ayu Lestari' => 'Jl. Dago No. 112, Kel. Lebak Siliwangi, Kec. Coblong, Kota Bandung 40132',
        'Budi Santoso' => 'Perum Griya Asri Blok C2 No. 7, Kec. Beji, Kota Depok 16424',
        'Citra Dewi' => 'Jl. Kaliurang Km 5 Gg. Megatruh No. 23, Kec. Depok, Sleman 55281',
        'Dimas Pratama' => 'Kost Putra Bu Yati kamar 12, Jl. Margonda Raya No. 45, Depok 16424',
        'Eka Putri' => 'Jl. Raya Darmo Permai II No. 18, Kec. Dukuh Pakis, Surabaya 60226',
        'Fajar Nugroho' => 'Jl. Tlogosari Raya No. 64, Kec. Pedurungan, Kota Semarang 50196',
        'Gita Maharani' => 'Jl. Gatot Subroto Barat No. 17, Denpasar Utara, Denpasar 80118',
        'Hendra Wijaya' => 'Ruko Golden Boulevard Blok F No. 9, Serpong, Tangerang Selatan 15322',
        'Intan Permata' => 'Jl. Veteran Dalam No. 31, Kec. Lowokwaru, Kota Malang 65145',
        'Joko Susilo' => 'Jl. Slamet Riyadi No. 208, Kec. Laweyan, Kota Surakarta 57141',
        'Kirana Ayu Wardhani' => 'Apartemen Kalibata City Tower Damar lt. 9, Pancoran, Jakarta Selatan 12750',
        'Lukman Hakim' => 'Jl. Setia Budi No. 88, Kec. Medan Selayang, Kota Medan 20132',
        'Maya Sari' => 'Jl. Perintis Kemerdekaan Km 10 No. 5, Tamalanrea, Makassar 90245',
        'Nanda Putra' => 'Jl. Cikutra Barat No. 40, Kec. Cibeunying Kaler, Kota Bandung 40124',
        'Nur Aisyah' => 'Jl. Pemuda No. 71, Rawamangun, Pulo Gadung, Jakarta Timur 13220',
        'Oki Setiawan' => 'Perumahan Taman Yasmin Sektor 3 No. 15, Bogor Barat, Kota Bogor 16112',
        'Putri Anggraini' => 'Jl. Jenderal Sudirman No. 120, Kec. Ilir Timur I, Palembang 30126',
        'Rizky Ramadhan' => 'Jl. Raya Jatiwaringin No. 27, Pondok Gede, Kota Bekasi 17411',
    ];

    // One digit too long for BCA, so nobody can send real money to it. The GoPay and Mandiri numbers have a wrong length too.
    private const BCA_ACCOUNT = '87204519360';

    private const PHONE_PREFIXES = ['62812', '62813', '62821', '62857', '62878', '62896'];

    private User $seller;

    private CarbonImmutable $now;

    /** @var array<string, string> */
    private array $phones = [];

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Accounts of real people do not matter here, so a live server can get fresh demo data next to them.
        if ($this->demoUsers()->exists()) {
            return;
        }

        if (app()->isProduction() && config('app.demo_password') === 'password') {
            throw new RuntimeException('Set DEMO_PASSWORD before seeding a live server, so the demo accounts do not use "password".');
        }

        // The demo orders go through the order methods, which email buyers; seeding sends nothing.
        Notification::fake();

        $this->now = CarbonImmutable::now();
        $clock = Carbon::getTestNow();

        try {
            $this->seedAccounts();
            $store = $this->seedStore();
            $this->seedCompletedBatch($store);
            $fulfilling = $this->seedFulfillingBatch($store);
            $this->seedCancelledBatch($store);
            $this->seedClosedBatch($store);
            $this->seedOpenBatch($store);
            $this->seedClosingSoonBatch($store);
            $this->seedDraftBatch($store);
            $this->seedReports($store, $fulfilling);
            $this->seedOtherSellers();
            $this->seedLogins();
            $this->seedSellerAlerts();
        } finally {
            Carbon::setTestNow($clock);
            Auth::forgetUser();
        }
    }

    /**
     * @return Builder<User>
     */
    private function demoUsers(): Builder
    {
        return User::query()->whereLike('email', '%@pokita.test');
    }

    /**
     * Moves the clock, so rows get the dates they would have had in a store that has been running for months.
     * It never passes the moment of seeding.
     */
    private function at(string $when): void
    {
        Carbon::setTestNow($this->now->modify($when)->min($this->now));
    }

    private function seedAccounts(): void
    {
        $this->at('-6 months 09:12');

        User::factory()->admin()->create([
            'name' => 'Bagas Prakoso',
            'email' => 'admin@pokita.test',
            'password' => config('app.demo_password'),
        ]);

        $this->at('-5 months 20:31');

        $this->seller = User::factory()->create([
            'name' => 'Rara Anindita',
            'email' => 'seller@pokita.test',
            'password' => config('app.demo_password'),
        ]);
    }

    private function seedStore(): Store
    {
        $store = Store::factory()->for($this->seller)->create([
            'name' => 'Titip Rara',
            'slug' => 'titip-rara',
            'logo_path' => $this->copyImage('titip-rara-logo.png', 'logos/titip-rara.png'),
        ]);

        $store->paymentMethods()->createMany([
            ['type' => PaymentMethodType::Bank, 'provider' => 'BCA', 'account_name' => 'Rara Anindita', 'account_number' => self::BCA_ACCOUNT],
            ['type' => PaymentMethodType::Ewallet, 'provider' => 'GoPay', 'account_name' => 'Rara Anindita', 'account_number' => '08120041738592'],
            ['type' => PaymentMethodType::Qris, 'provider' => 'QRIS', 'account_name' => 'Titip Rara', 'qris_image_path' => $this->copyImage('titip-rara-qris.png', 'qris/titip-rara.png')],
        ]);

        $this->at('-5 months +3 days 10:05');
        $store->forceFill(['verified_at' => now()])->save();

        return $store;
    }

    private function seedCompletedBatch(Store $store): void
    {
        $batch = $this->batch($store, 'PO Tokyo Banana Batch 6', '-50 days 18:00', '-40 days 21:00', BatchStatus::Completed);
        $banana = $this->product($batch, 'Tokyo Banana (isi 8)', 185000, 15, 'tokyo-banana.jpg');

        foreach ([
            ['Putri Anggraini', 1, '-48 days 19:20', 'JP7714820365'],
            ['Rizky Ramadhan', 2, '-47 days 12:41', 'JP7714820378'],
            ['Citra Dewi', 1, '-45 days 20:08', 'JP7714820381'],
            ['Hendra Wijaya', 3, '-41 days 08:55', 'JP7714820394'],
        ] as [$name, $qty, $when, $tracking]) {
            $order = $this->placeOrder($batch, $name, $when, [[$banana, $qty]]);
            $this->pay($order, PaymentType::Full, $when.' +35 minutes');
            $this->advance($order, '-38 days 10:00', FulfillmentStatus::Processing);
            $this->advance($order, '-33 days 16:30', FulfillmentStatus::Ready);
            $this->ship($order, '-32 days 14:15', $tracking);
            $this->advance($order, '-28 days 11:00', FulfillmentStatus::Completed);
        }

        // Hendra has not written one, so his order page shows the empty form.
        foreach ([
            ['Putri Anggraini', '-27 days 19:42', 5, 'Dusnya utuh karena dibungkus bubble wrap tebal, dan kedaluwarsanya masih lama. Titip lagi kalau ada batch berikutnya.'],
            ['Rizky Ramadhan', '-26 days 08:17', 5, null],
            ['Citra Dewi', '-24 days 21:05', 3, "Rasanya enak dan asli, tapi dua dari delapan penyok waktu sampai.\nKirimnya juga mundur beberapa hari dari jadwal."],
        ] as [$name, $when, $rating, $comment]) {
            $this->at($when);
            $batch->orders()->where('customer_name', $name)->firstOrFail()->saveReview($rating, $comment);
        }
    }

    /**
     * Its orders cover every fulfilment status and every payment status except Expired, which the closed batch has.
     */
    private function seedFulfillingBatch(Store $store): Batch
    {
        $batch = $this->batch($store, 'PO Totebag Kanvas Batch 3', '-20 days 17:00', '-5 days 21:00', BatchStatus::Fulfilling, DpType::Fixed, 25000);
        $batch->update(['allow_pickup' => true, 'pickup_location' => 'Stasiun Tebet, pintu timur. Sabtu 10.00 sampai 13.00']);

        $plain = $this->product($batch, 'Totebag Kanvas Polos', 65000, 40, 'totebag-polos.jpg');
        $black = $plain->variants()->create(['name' => 'Hitam']);
        $cream = $plain->variants()->create(['name' => 'Krem']);
        $printed = $this->product($batch, 'Totebag Kanvas Sablon', 80000, 30, 'totebag-sablon.jpg');

        $lukman = $this->placeOrder($batch, 'Lukman Hakim', '-19 days 19:26', [[$printed, 2]]);
        $this->pay($lukman, PaymentType::Dp, '-19 days 19:58');

        $kirana = $this->placeOrder($batch, 'Kirana Ayu Wardhani', '-17 days 12:13', [[$printed, 1], [$plain, 1, $cream]]);
        $this->pay($kirana, PaymentType::Dp, '-17 days 12:16');

        $maya = $this->placeOrder($batch, 'Maya Sari', '-16 days 21:47', [[$plain, 1, $black]]);
        $this->pay($maya, PaymentType::Dp, '-15 days 07:30');

        $joko = $this->placeOrder($batch, 'Joko Susilo', '-14 days 16:02', [[$plain, 3, $black]]);
        $this->pay($joko, PaymentType::Dp, '-14 days 16:40');

        $nanda = $this->placeOrder($batch, 'Nanda Putra', '-12 days 23:18', [[$printed, 1]]);

        $intan = $this->placeOrder($batch, 'Intan Permata', '-10 days 09:34', [[$printed, 1]]);
        $this->pay($intan, PaymentType::Dp, '-9 days 18:05');

        $hendra = $this->placeOrder($batch, 'Hendra Wijaya', '-8 days 13:51', [[$plain, 2, $cream]]);
        $this->pay($hendra, PaymentType::Dp, '-8 days 14:27');

        $gita = $this->placeOrder($batch, 'Gita Maharani', '-6 days 20:39', [[$printed, 2]]);
        $this->attempt($gita, PaymentType::Dp, PaymentAttemptStatus::Rejected, '-6 days 20:52');

        $fajar = $this->placeOrder($batch, 'Fajar Nugroho', '-5 days 19:07', [[$plain, 1, $black]]);
        $this->attempt($fajar, PaymentType::Dp, PaymentAttemptStatus::Pending, '-5 days 19:15');

        $this->advance($nanda, '-9 days 10:20', FulfillmentStatus::Cancelled);
        $this->advance($maya, '-7 days 11:05', FulfillmentStatus::Cancelled);
        $this->sendBack($maya, '-7 days 15:40', 'BCA', '5271083396012');

        $rizky = $this->placeOrder($batch, 'Rizky Ramadhan', '-11 days 17:22', [[$printed, 1]], DeliveryMethod::Pickup);
        $this->pay($rizky, PaymentType::Dp, '-11 days 17:40');

        foreach ([$lukman, $kirana, $joko, $intan, $rizky] as $order) {
            $this->advance($order, '-4 days 09:15', FulfillmentStatus::Processing);
            $this->advance($order, '-3 days 13:00', FulfillmentStatus::Ready);
        }

        $this->advance($hendra, '-4 days 09:15', FulfillmentStatus::Processing);

        $this->pay($lukman, PaymentType::Final, '-3 days 13:42');
        $this->pay($kirana, PaymentType::Final, '-3 days 19:10');
        $this->pay($joko, PaymentType::Final, '-1 day 20:23');
        $this->pay($rizky, PaymentType::Final, '-2 days 08:14');
        $this->ship($lukman, '-3 days 16:30', 'JP7715093412');
        $this->ship($kirana, '-2 days 15:10', 'JP7715093427');
        $this->advance($rizky, '-1 day 10:25', FulfillmentStatus::PickedUp);
        $this->advance($lukman, '-1 day 12:35', FulfillmentStatus::Completed);
        $this->at('-10 hours');
        $lukman->saveReview(4, 'Sablonnya rapi dan kanvasnya tebal. Talinya sedikit lebih pendek dari yang saya kira.');

        $this->at('-6 days 10:05');
        $batch->updates()->create(['message' => 'Bahan kanvas sudah datang, mulai dijahit dan disablon minggu ini.']);
        $this->at('-3 days 13:10');
        $batch->updates()->create(['message' => "Semua totebag sudah jadi.\nYang sudah lunas dikirim mulai hari ini. Yang ambil sendiri, ditunggu Sabtu di Stasiun Tebet."]);

        return $batch;
    }

    private function seedCancelledBatch(Store $store): void
    {
        $batch = $this->batch($store, 'PO Kaos Lengan Panjang', '-13 days 18:00', '+2 days 21:00', BatchStatus::Cancelled);
        $this->product($batch, 'Kaos Lengan Panjang', 120000, 30, 'kaos-lengan-panjang.jpg');
    }

    private function seedClosedBatch(Store $store): void
    {
        $batch = $this->batch($store, 'PO Kit Kat Jepang Batch 4', '-10 days 18:00', '-1 day 21:00', BatchStatus::Closed);
        $batch->update(['payment_window_hours' => 24, 'flat_shipping_fee' => null]);
        $kitkat = $this->product($batch, 'Kit Kat Jepang', 95000, 20, 'kitkat-jepang.jpg');

        foreach ([
            ['Nur Aisyah', 2, '-9 days 10:22'],
            ['Oki Setiawan', 1, '-7 days 21:14'],
            ['Eka Putri', 4, '-4 days 18:37'],
            ['Putri Anggraini', 3, '-2 days 11:49'],
        ] as [$name, $qty, $when]) {
            $order = $this->placeOrder($batch, $name, $when, [[$kitkat, $qty]]);
            $this->pay($order, PaymentType::Full, $when.' +22 minutes');
        }

        // Eka paid for four, but one could not be bought, so part of the money goes back.
        $eka = $batch->orders()->where('customer_name', 'Eka Putri')->firstOrFail();
        $this->at('-14 hours');
        Auth::setUser($store->user);
        $eka->setShippingFee(15000);
        $eka->setUnavailable([$eka->items()->firstOrFail()->id => 1]);

        $unpaid = $this->placeOrder($batch, 'Gita Maharani', '-6 days 15:28', [[$kitkat, 5]]);
        $this->at('-5 days 16:00');
        $unpaid->expireIfOverdue();
    }

    private function seedOpenBatch(Store $store): void
    {
        $batch = $this->batch($store, 'PO Snack Jepang Batch 7', '-6 days 18:00', '+14 days 21:00', BatchStatus::Open, DpType::Percent, 50);

        $batch->update(['payment_window_hours' => 24]);
        $banana = $this->product($batch, 'Tokyo Banana (isi 8)', 185000, 20, 'tokyo-banana.jpg');
        $kitkat = $this->product($batch, 'Kit Kat Jepang', 95000, 30, 'kitkat-jepang.jpg');
        $praline = $this->product($batch, 'Cokelat Praline Jepang (isi 25)', 250000, null, 'cokelat-praline.jpg');

        $matcha = $kitkat->variants()->create(['name' => 'Matcha']);
        $strawberry = $kitkat->variants()->create(['name' => 'Stroberi']);
        $sake = $kitkat->variants()->create(['name' => 'Sake', 'extra_price' => 10000]);

        $order = $this->placeOrder($batch, 'Budi Santoso', '-5 days 19:44', [[$kitkat, 3, $matcha], [$praline, 1]]);
        $this->pay($order, PaymentType::Dp, '-5 days 19:49');

        $order = $this->placeOrder($batch, 'Citra Dewi', '-4 days 12:08', [[$kitkat, 2, $sake]]);
        $this->pay($order, PaymentType::Dp, '-4 days 12:31');

        $order = $this->placeOrder($batch, 'Rizky Ramadhan', '-3 days 21:16', [[$banana, 2], [$kitkat, 1, $strawberry]]);
        $this->pay($order, PaymentType::Dp, '-3 days 21:55');

        $order = $this->placeOrder($batch, 'Kirana Ayu Wardhani', '-2 days 08:27', [[$banana, 1], [$praline, 1]]);
        $this->pay($order, PaymentType::Dp, '-2 days 09:03');

        $order = $this->placeOrder($batch, 'Dimas Pratama', '-1 day 20:50', [[$kitkat, 2, $matcha]]);
        $this->pay($order, PaymentType::Dp, '-1 day 21:12');

        $order = $this->placeOrder($batch, 'Ayu Lestari', '-95 minutes', [[$banana, 2]]);
        $this->attempt($order, PaymentType::Dp, PaymentAttemptStatus::Pending, '-81 minutes');

        $this->placeOrder($batch, 'Intan Permata', '-26 minutes', [[$kitkat, 1, $strawberry], [$praline, 1]]);
    }

    /**
     * Closes ten minutes after seeding, to show automatic closing.
     */
    private function seedClosingSoonBatch(Store $store): void
    {
        $batch = $this->batch($store, 'PO Kaos Angkatan 2026', '-3 days 18:00', '+10 minutes', BatchStatus::Open);
        $batch->update(['allow_pickup' => true, 'pickup_location' => 'Kantin Fakultas Ekonomi, gedung B. Senin sampai Jumat, 11.00 sampai 14.00']);

        $shirt = $this->product($batch, 'Kaos Angkatan', 85000, 50, 'kaos-angkatan.jpg');
        $sizes = [];
        foreach (['S' => 0, 'M' => 0, 'L' => 0, 'XL' => 5000, 'XXL' => 10000] as $size => $extra) {
            $sizes[$size] = $shirt->variants()->create(['name' => $size, 'extra_price' => $extra]);
        }

        $order = $this->placeOrder($batch, 'Dimas Pratama', '-2 days 19:33', [[$shirt, 2, $sizes['M']]]);
        $this->pay($order, PaymentType::Full, '-2 days 19:37');

        $order = $this->placeOrder($batch, 'Nanda Putra', '-1 day 13:21', [[$shirt, 1, $sizes['L']], [$shirt, 1, $sizes['S']]]);
        $this->pay($order, PaymentType::Full, '-1 day 13:58');

        $order = $this->placeOrder($batch, 'Eka Putri', '-52 minutes', [[$shirt, 1, $sizes['XL']]]);
        $this->attempt($order, PaymentType::Full, PaymentAttemptStatus::Pending, '-44 minutes');
    }

    private function seedDraftBatch(Store $store): void
    {
        $batch = $this->batch($store, 'PO Cokelat Jepang Batch 2', '+7 days 18:00', '+21 days 21:00', BatchStatus::Draft);
        $this->product($batch, 'Cokelat Praline Jepang (isi 25)', 250000, 40, 'cokelat-praline.jpg');
    }

    /**
     * The unverified store gives the sample reports and the admin's verify action a target.
     */
    private function seedReports(Store $store, Batch $batch): void
    {
        $this->at('-8 days 22:47');

        $suspicious = Store::factory()
            ->for(User::factory()->state([
                'name' => 'Rina Wulandari',
                'email' => 'newseller@pokita.test',
                'password' => config('app.demo_password'),
            ]))
            ->create(['name' => 'Sepatu Murah Banget', 'slug' => 'sepatu-murah-banget']);
        $suspicious->paymentMethods()->create(['type' => PaymentMethodType::Bank, 'provider' => 'BRI', 'account_name' => 'Rina Wulandari', 'account_number' => '002109482715533']);

        $shoes = $this->batch($suspicious, 'PO Sepatu Lari Diskon 90%', '-1 day 08:00', '+3 days 21:00', BatchStatus::Open);
        $this->product($shoes, 'Sepatu Lari', 99000, 100, 'sepatu-lari.jpg');

        $this->report($suspicious, null, '-6 days 14:20', ReportStatus::Reviewed, 'Penjual minta transfer ke rekening pribadi lewat chat, bukan lewat halaman pesanan.');
        $this->report($store, $batch, '-2 days 10:11', ReportStatus::ActedOn, 'Pesanan sudah lunas tapi belum ada kabar pengiriman.');
        $this->report($suspicious, $shoes, '-3 hours', ReportStatus::Open, 'Harga terlalu murah untuk sepatu bermerek, curiga penipuan.');
    }

    /**
     * More sellers, so the admin pages look like a platform and not like one shop.
     */
    private function seedOtherSellers(): void
    {
        foreach ([
            ['Clarissa Wijaya', 'clarissa@pokita.test', 'Manis Titip', true, '-95 days 19:40', 'PO Cokelat Akhir Tahun', 'Cokelat Praline Jepang (isi 25)', 245000, 'cokelat-praline.jpg', ['Kirana Ayu Wardhani', 'Oki Setiawan', 'Gita Maharani', 'Budi Santoso']],
            ['Andre Setiadi', 'andre@pokita.test', 'Kaos Komunitas', true, '-61 days 13:25', 'PO Kaos Lari Pagi', 'Kaos Lengan Panjang', 115000, 'kaos-lengan-panjang.jpg', ['Joko Susilo', 'Rizky Ramadhan', 'Lukman Hakim', 'Fajar Nugroho']],
            ['Mega Puspitasari', 'mega@pokita.test', 'Tas Kanvas Mega', false, '-12 days 21:08', 'PO Totebag Wisuda', 'Totebag Kanvas Sablon', 78000, 'totebag-sablon.jpg', ['Nur Aisyah', 'Maya Sari', 'Putri Anggraini', 'Ayu Lestari']],
        ] as $index => [$name, $email, $storeName, $verified, $joined, $title, $productName, $price, $image, $buyers]) {
            $this->at($joined);

            $store = Store::factory()
                ->for(User::factory()->state(['name' => $name, 'email' => $email, 'password' => config('app.demo_password')]))
                ->create(['name' => $storeName, 'slug' => Str::slug($storeName), 'verified_at' => $verified ? now()->addDays(2) : null]);
            $store->paymentMethods()->create(['type' => PaymentMethodType::Bank, 'provider' => 'Mandiri', 'account_name' => $name, 'account_number' => '13700'.$index.'48215']);

            $batch = $this->batch($store, $title, '-4 days 17:00', '+'.(6 + $index).' days 21:00', BatchStatus::Open);
            $product = $this->product($batch, $productName, $price, 50, $image);

            foreach ($buyers as $position => $buyer) {
                $when = '-'.(76 - $position * 19 - $index * 3).' hours';
                $order = $this->placeOrder($batch, $buyer, $when, [[$product, 1 + $position % 2]]);

                if ($position !== 3) {
                    $this->pay($order, PaymentType::Full, $when.' +6 minutes');
                }
            }
        }
    }

    /**
     * The IP addresses come from the range reserved for documentation, so they belong to nobody.
     */
    private function seedLogins(): void
    {
        $browsers = [
            'Mozilla/5.0 (Linux; Android 15; SM-A556E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Mobile Safari/537.36',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.6 Mobile/15E148 Safari/604.1',
        ];
        $logins = [];

        foreach ($this->demoUsers()->oldest('id')->get() as $index => $user) {
            $login = ['user' => $user, 'ip_address' => '203.0.113.'.(20 + $index * 7), 'user_agent' => $browsers[$index % 3]];

            if (! $user->isAdmin()) {
                $logins[] = [...$login, 'type' => LoginType::SignUp, 'at' => $user->created_at?->toImmutable()];
            }

            foreach ([3, 1] as $daysAgo) {
                $logins[] = [...$login, 'type' => LoginType::LogIn, 'at' => $this->now->modify("-{$daysAgo} days")->setTime(8 + $index * 2, 12 + $index * 6)];
            }
        }

        // The admin's list is sorted by id, so save them in the order they happened.
        foreach (collect($logins)->sortBy('at') as ['user' => $user, 'at' => $at, 'type' => $type, 'ip_address' => $ip, 'user_agent' => $browser]) {
            Carbon::setTestNow($at);
            $user->loginRecords()->create(['email' => $user->email, 'type' => $type, 'ip_address' => $ip, 'user_agent' => $browser]);
        }
    }

    /**
     * The seller's bell for the orders, proofs and reviews of the last day. Seeding fakes notifications, so these are saved by hand.
     */
    private function seedSellerAlerts(): void
    {
        $ownBatch = fn ($batches) => $batches->whereRelation('store', 'user_id', $this->seller->id);

        $orders = Order::query()->whereHas('batch', $ownBatch)->where('created_at', '>=', $this->now->subDay())->with('batch')->get();
        $proofs = Payment::query()
            ->where('status', PaymentAttemptStatus::Pending)
            ->whereHas('order.batch', $ownBatch)
            ->with('order')
            ->get();
        $reviews = Review::query()->whereHas('order.batch', $ownBatch)->where('created_at', '>=', $this->now->subDay())->with('order.batch')->get();

        foreach ($orders->toBase()->concat($proofs)->concat($reviews)->sortBy('created_at') as $row) {
            $alert = match (true) {
                $row instanceof Order => new NewOrder($row),
                $row instanceof Review => new NewReview($row),
                default => new ProofUploaded($row),
            };
            Carbon::setTestNow($row->created_at);

            $this->seller->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => $alert::class,
                'data' => $alert->toArray($this->seller),
                'read_at' => $row->created_at?->isBefore($this->now->subHours(12)) ? now()->addHour() : null,
            ]);
        }
    }

    private function report(Store $store, ?Batch $batch, string $when, ReportStatus $status, string $reason): void
    {
        $this->at($when);

        Report::factory()->for($store)->create([
            'batch_id' => $batch?->id,
            'reporter_contact' => $this->newPhone(),
            'reason' => $reason,
            'status' => $status,
        ]);
    }

    private function batch(Store $store, string $title, string $opens, string $closes, BatchStatus $status, DpType $dpType = DpType::None, int $dpValue = 0): Batch
    {
        $this->at($opens);

        return Batch::factory()->for($store)->create([
            'title' => $title,
            'slug' => Str::slug($title),
            'status' => $status,
            'opens_at' => $this->now->modify($opens),
            'closes_at' => $this->now->modify($closes),
            'dp_type' => $dpType,
            'dp_value' => $dpValue,
            'flat_shipping_fee' => 15000,
        ]);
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
     * Copies item names and prices the way checkout does. Buyers here gave no email, because changing
     * a demo order's status on a live server would write to whoever owns the address.
     *
     * @param  list<array{0: Product, 1: int, 2?: ProductVariant}>  $lines
     */
    private function placeOrder(Batch $batch, string $customerName, string $when, array $lines, DeliveryMethod $delivery = DeliveryMethod::Shipping): Order
    {
        $this->at($when);

        $items = collect($lines)->map(function (array $line) {
            [$product, $qty] = $line;
            $variant = $line[2] ?? null;

            return [
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'item_name' => $variant ? "{$product->name} ({$variant->name})" : $product->name,
                'unit_price' => $product->price + ($variant->extra_price ?? 0),
                'qty' => $qty,
            ];
        });

        $subtotal = $items->sum(fn (array $item) => $item['unit_price'] * $item['qty']);

        $order = Order::factory()->for($batch)->create([
            'customer_name' => $customerName,
            'customer_whatsapp' => $this->phones[$customerName] ??= $this->newPhone(),
            'customer_email' => null,
            'delivery_method' => $delivery,
            'shipping_address' => $delivery === DeliveryMethod::Shipping ? self::CUSTOMERS[$customerName] : null,
            'shipping_fee' => $batch->shippingFeeFor($delivery),
            'subtotal' => $subtotal,
            'dp_amount' => $batch->dpAmountFor($subtotal),
            'payment_due_at' => $batch->payment_window_hours === null ? null : now()->addHours($batch->payment_window_hours),
        ]);

        $order->items()->forceCreateMany($items->all());
        $order->logEvent(OrderEventType::Placed, $order->total());

        return $order;
    }

    /**
     * Two digits longer than a real number, so the WhatsApp links of the demo orders reach nobody.
     */
    private function newPhone(): string
    {
        return fake()->randomElement(self::PHONE_PREFIXES).fake()->unique()->numerify('##########');
    }

    /**
     * An attempt that is not paid: pending or rejected.
     */
    private function attempt(Order $order, PaymentType $type, PaymentAttemptStatus $status, string $when): Payment
    {
        $this->at($when);

        $number = $order->payments()->where('type', $type)->count() + 1;
        $amount = $type === PaymentType::Dp ? $order->dp_amount : $order->amountDue();
        $rejected = $status === PaymentAttemptStatus::Rejected;

        $payment = Payment::factory()->for($order)->create([
            'type' => $type,
            'amount' => $amount,
            'status' => $status,
            'proof_path' => $this->transferReceipt("proofs/{$order->code}-{$type->value}-{$number}.jpg", $order->customer_name, $order->batch->store->paymentMethods()->oldest('id')->firstOrFail(), $amount, blurred: $rejected),
            'rejection_reason' => $rejected ? 'Bukti transfer buram, mohon unggah ulang.' : null,
            'verified_by' => $rejected ? $order->batch->store->user_id : null,
        ]);
        $order->logEvent(OrderEventType::ProofSent, $amount);

        if ($rejected) {
            $order->logEvent(OrderEventType::ProofRejected, $amount, $payment->rejection_reason, $payment->verified_by, now()->addMinutes(9));
        }

        return $payment;
    }

    /**
     * The seller confirms the payment a few minutes after it was made.
     */
    private function pay(Order $order, PaymentType $type, string $when): void
    {
        $payment = $this->attempt($order, $type, PaymentAttemptStatus::Pending, $when);

        $payment->verified_by = $order->batch->store->user_id;
        $this->at($when.' +12 minutes');

        $order->recordPayment($payment);
    }

    private function sendBack(Order $order, string $when, string $bank, string $accountNumber): void
    {
        $this->at($when);
        Auth::setUser($order->batch->store->user);

        $account = new PaymentMethod(['type' => PaymentMethodType::Bank, 'provider' => $bank, 'account_name' => $order->customer_name, 'account_number' => $accountNumber]);
        $order->markRefunded($this->transferReceipt("refunds/{$order->code}.jpg", $order->batch->store->user->name, $account, $order->refundOwed(), blurred: false));
    }

    private function advance(Order $order, string $when, FulfillmentStatus $status): void
    {
        $this->at($when);
        Auth::setUser($order->batch->store->user);
        $order->updateFulfillmentStatus($status);
    }

    private function ship(Order $order, string $when, string $trackingNumber): void
    {
        $order->update(['tracking_number' => $trackingNumber]);
        $this->advance($order, $when, FulfillmentStatus::Shipped);
    }

    /**
     * Draws a receipt with the order's own amount and date, in the style of a banking app's screenshot.
     */
    private function transferReceipt(string $path, string $sender, PaymentMethod $account, int $amount, bool $blurred): string
    {
        $image = imagecreatetruecolor(540, 760);
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        $green = (int) imagecolorallocate($image, 22, 128, 92);
        $dark = (int) imagecolorallocate($image, 32, 38, 46);
        $grey = (int) imagecolorallocate($image, 112, 120, 130);

        imagefill($image, 0, 0, $white);
        imagefilledrectangle($image, 0, 0, 540, 170, $green);
        $this->write($image, 24, 40, 75, $white, 'Transfer Berhasil', bold: true);
        $this->write($image, 14, 40, 115, $white, datetime_wib(now()));

        $rows = ['Nominal' => rupiah($amount), 'Dari' => $sender, 'Ke' => $account->account_name, 'Rekening tujuan' => $account->provider.' '.$account->account_number, 'Biaya admin' => 'Rp 0', 'No. referensi' => now()->format('ymdHis').fake()->numerify('######')];
        $y = 225;

        foreach ($rows as $label => $value) {
            $this->write($image, 12, 40, $y, $grey, $label);
            $this->write($image, 18, 40, $y + 34, $dark, $value, bold: true);
            $y += 88;
        }

        if ($blurred) {
            $small = imagescale($image, 54, 76);
            $image = ($small ? imagescale($small, 540, 760) : false) ?: $image;
        }

        ob_start();
        imagejpeg($image, null, 85);

        if (! Storage::disk('private')->put($path, (string) ob_get_clean())) {
            throw new RuntimeException("The demo receipt {$path} could not be saved.");
        }

        return $path;
    }

    private function write(GdImage $image, int $size, int $x, int $y, int $color, string $text, bool $bold = false): void
    {
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans'.($bold ? '-Bold' : '').'.ttf');

        imagettftext($image, $size, 0, $x, $y, $color, $font, $text);
    }

    private function copyImage(string $file, string $path): string
    {
        if (! Storage::disk('public')->put($path, File::get(database_path("seeders/images/{$file}")))) {
            throw new RuntimeException("The demo image {$file} could not be saved.");
        }

        return $path;
    }
}
