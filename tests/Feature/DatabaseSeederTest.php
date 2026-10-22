<?php

use App\Actions\PlaceOrder;
use App\Enums\BatchStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\PaymentAttemptStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentStatus;
use App\Enums\ReportStatus;
use App\Enums\Role;
use App\Models\Batch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Report;
use App\Models\User;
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

test('the demo data covers every status in use', function () {
    $this->seed();

    // Nothing marks an order Expired yet.
    $paymentStatuses = array_values(array_filter(PaymentStatus::cases(), fn ($status) => $status !== PaymentStatus::Expired));

    expect(Order::pluck('payment_status')->unique()->values()->all())->toEqualCanonicalizing($paymentStatuses)
        ->and(Order::pluck('fulfillment_status')->unique()->values()->all())->toEqualCanonicalizing(FulfillmentStatus::cases())
        ->and(Payment::pluck('status')->unique()->values()->all())->toEqualCanonicalizing(PaymentAttemptStatus::cases())
        ->and(Batch::pluck('status')->unique()->values()->all())->toEqualCanonicalizing(BatchStatus::cases())
        ->and(Report::pluck('status')->unique()->values()->all())->toEqualCanonicalizing(ReportStatus::cases());
});

test('the seeder copies the demo images into storage', function () {
    $this->seed();

    $proof = Payment::whereNotNull('proof_path')->firstOrFail();

    Storage::disk('public')->assertExists('logos/jastip-demo.png');
    Storage::disk('private')->assertExists($proof->proof_path);
});

test('every transfer proof waiting for the seller has its file', function () {
    $this->seed();

    $waiting = Payment::query()
        ->where('method', PaymentChannel::Manual)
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
