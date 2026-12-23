<?php

use App\Actions\PlaceOrder;
use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderEventType;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('private');
});

test('the seeder creates the demo accounts with the demo password', function () {
    config(['app.demo_password' => 'secret-demo']);

    $this->seed();

    $admin = User::where('email', 'admin@pokita.test')->firstOrFail();
    $seller = User::where('email', 'seller@pokita.test')->firstOrFail();

    expect($admin->role)->toBe(Role::Admin)
        ->and($seller->role)->toBe(Role::Seller)
        ->and($seller->store?->verified_at)->not->toBeNull()
        ->and(Hash::check('secret-demo', $admin->password))->toBeTrue();
});

test('the seeder can run twice without duplicating data', function () {
    $this->seed();
    $counts = [User::count(), Order::count(), Payment::count()];

    $this->seed();

    expect([User::count(), Order::count(), Payment::count()])->toBe($counts);
});

test('the demo data can be replaced without touching the accounts of real people', function () {
    $person = User::factory()->create(['email' => 'someone@example.com']);
    $this->seed();
    $orders = Order::count();

    User::whereLike('email', '%@pokita.test')->delete();
    $this->seed();

    expect($person->fresh()?->only('name', 'email', 'password'))->toBe($person->only('name', 'email', 'password'))
        ->and($person->loginRecords()->count())->toBe(0)
        ->and(User::count())->toBe(7)
        ->and(Order::count())->toBe($orders);
});

test('the demo data covers every status in use', function () {
    $this->seed();

    expect(Order::pluck('payment_status')->unique()->values()->all())->toEqualCanonicalizing(PaymentStatus::cases())
        ->and(Order::pluck('fulfillment_status')->unique()->values()->all())->toEqualCanonicalizing(FulfillmentStatus::cases())
        // Only payments from before every payment was a transfer can be Failed.
        ->and(Payment::pluck('status')->unique()->values()->all())->toEqualCanonicalizing([PaymentAttemptStatus::Pending, PaymentAttemptStatus::Paid, PaymentAttemptStatus::Rejected])
        ->and(Batch::pluck('status')->unique()->values()->all())->toEqualCanonicalizing(BatchStatus::cases())
        ->and(Report::pluck('status')->unique()->values()->all())->toEqualCanonicalizing(ReportStatus::cases());
});

test('the demo reviews differ and come after their order was completed', function () {
    $this->seed();

    $reviews = Review::with('order.events')->get();

    expect($reviews->pluck('rating')->unique()->count())->toBeGreaterThan(2)
        ->and(Order::where('fulfillment_status', FulfillmentStatus::Completed)->whereDoesntHave('review')->count())->toBe(1);

    $reviews->each(function (Review $review) {
        $completed = $review->order->events->firstWhere('type', OrderEventType::Completed);

        expect($review->created_at->isAfter($completed?->created_at))->toBeTrue()
            ->and($review->created_at->isAfter(now()))->toBeFalse();
    });
});

test('the seeder copies the demo images into storage', function () {
    $this->seed();

    $proof = Payment::whereNotNull('proof_path')->firstOrFail();

    Storage::disk('public')->assertExists('logos/titip-rara.png');
    Storage::disk('private')->assertExists($proof->proof_path);
});

test('every transfer proof waiting for the seller has its file', function () {
    $this->seed();

    $waiting = Payment::query()
        ->where('status', PaymentAttemptStatus::Pending)
        ->get();

    expect($waiting)->not->toBeEmpty();

    $waiting->each(function (Payment $payment) {
        expect($payment->proof_path)->not->toBeNull();
        Storage::disk('private')->assertExists($payment->proof_path);
    });
});

test('a live server is not seeded with the default demo password', function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.demo_password' => 'password']);

    expect(fn () => $this->artisan('db:seed', ['--force' => true])->run())
        ->toThrow(RuntimeException::class, 'Set DEMO_PASSWORD before seeding a live server');
    expect(User::query()->exists())->toBeFalse();

    config(['app.demo_password' => 'a-real-secret']);
    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

    expect(Hash::check('a-real-secret', User::where('email', 'seller@pokita.test')->firstOrFail()->password))->toBeTrue();
});

test('seeded order codes use only the characters real codes use', function () {
    $this->seed();

    expect(Order::pluck('code')->all())->not->toBeEmpty()->each->toMatch('/^['.PlaceOrder::CODE_ALPHABET.']{6}$/');
});

test('the demo data is spread over time and leaves the clock alone', function () {
    $this->travelTo('2026-10-24 09:00');

    $this->seed();

    expect(now()->toDateTimeString())->toBe('2026-10-24 09:00:00')
        ->and(Payment::whereNotNull('paid_at')->get()->map(fn (Payment $payment) => $payment->paid_at->toDateString())->unique()->count())->toBeGreaterThan(15)
        ->and(Order::where('created_at', '>', now())->count())->toBe(0)
        ->and(Payment::where('paid_at', '>', now())->count())->toBe(0)
        ->and(Batch::where('status', BatchStatus::Open)->where('closes_at', '>', now())->count())->toBeGreaterThan(4);
});

test('every open demo batch has a way to pay', function () {
    $this->seed();

    expect(Batch::where('status', BatchStatus::Open)->whereDoesntHave('store.paymentMethods')->pluck('title')->all())->toBe([]);
});

test('a demo image that cannot be saved stops the seeder', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')->andReturn(false);
    Storage::set('public', $disk);

    expect(fn () => $this->seed())->toThrow(RuntimeException::class, 'could not be saved');
});
