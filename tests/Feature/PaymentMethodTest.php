<?php

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Models\Batch;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Store;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->store = Store::factory()->create();
    $this->actingAs($this->store->user);
});

test('the payment accounts page lists the seller\'s accounts', function () {
    PaymentMethod::factory()->for($this->store)->create(['provider' => 'BCA']);
    PaymentMethod::factory()->create(['provider' => 'Bank Orang Lain']);

    $this->get(route('payment-methods.index'))
        ->assertOk()
        ->assertSee('BCA')
        ->assertDontSee('Bank Orang Lain');
});

test('a seller can add a bank account', function () {
    $this->get(route('payment-methods.create'))->assertOk();

    $this->post(route('payment-methods.store'), [
        'type' => 'bank',
        'provider' => 'BCA',
        'account_name' => 'Siti Rahma',
        'account_number' => '1234567890',
    ])->assertRedirect(route('payment-methods.index'));

    expect($this->store->paymentMethods()->sole())
        ->type->toBe(PaymentMethodType::Bank)
        ->account_number->toBe('1234567890')
        ->qris_image_path->toBeNull();
});

test('a bank account needs an account number', function () {
    $this->post(route('payment-methods.store'), [
        'type' => 'bank',
        'provider' => 'BCA',
        'account_name' => 'Siti Rahma',
    ])->assertSessionHasErrors('account_number');
});

test('a QRIS account needs an image and stores it on the public disk', function () {
    $this->post(route('payment-methods.store'), [
        'type' => 'qris',
        'provider' => 'QRIS',
        'account_name' => 'Toko Siti',
    ])->assertSessionHasErrors('qris_image');

    $this->post(route('payment-methods.store'), [
        'type' => 'qris',
        'provider' => 'QRIS',
        'account_name' => 'Toko Siti',
        'account_number' => '1234567890',
        'qris_image' => UploadedFile::fake()->image('qris.png'),
    ])->assertRedirect(route('payment-methods.index'));

    $paymentMethod = $this->store->paymentMethods()->sole();

    expect($paymentMethod->account_number)->toBeNull();
    Storage::disk('public')->assertExists($paymentMethod->qris_image_path);
});

test('a file sent with a bank account is ignored', function () {
    $this->post(route('payment-methods.store'), [
        'type' => 'bank',
        'provider' => 'BCA',
        'account_name' => 'Siti Rahma',
        'account_number' => '1234567890',
        'qris_image' => UploadedFile::fake()->create('shell.php', 1, 'text/x-php'),
    ])->assertSessionHasNoErrors();

    expect($this->store->paymentMethods()->sole()->qris_image_path)->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('a seller can edit an account and keep its QRIS image', function () {
    $path = UploadedFile::fake()->image('qris.png')->store('qris', 'public');
    $paymentMethod = PaymentMethod::factory()->for($this->store)->qris()->create(['qris_image_path' => $path]);

    $this->get(route('payment-methods.edit', $paymentMethod))->assertOk();

    $this->put(route('payment-methods.update', $paymentMethod), [
        'type' => 'qris',
        'provider' => 'QRIS GoPay',
        'account_name' => 'Toko Siti',
    ])->assertRedirect(route('payment-methods.index'));

    expect($paymentMethod->refresh())
        ->provider->toBe('QRIS GoPay')
        ->qris_image_path->toBe($path);
});

test('changing a QRIS account to a bank account removes its image', function () {
    $path = UploadedFile::fake()->image('qris.png')->store('qris', 'public');
    $paymentMethod = PaymentMethod::factory()->for($this->store)->qris()->create(['qris_image_path' => $path]);

    $this->put(route('payment-methods.update', $paymentMethod), [
        'type' => 'bank',
        'provider' => 'BCA',
        'account_name' => 'Siti Rahma',
        'account_number' => '1234567890',
    ])->assertRedirect(route('payment-methods.index'));

    expect($paymentMethod->refresh()->qris_image_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('deleting a QRIS account removes its image', function () {
    $path = UploadedFile::fake()->image('qris.png')->store('qris', 'public');
    $paymentMethod = PaymentMethod::factory()->for($this->store)->qris()->create(['qris_image_path' => $path]);

    $this->delete(route('payment-methods.destroy', $paymentMethod))
        ->assertRedirect(route('payment-methods.index'));

    expect($paymentMethod->fresh())->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

test('a seller cannot edit or delete another seller\'s account', function () {
    $other = PaymentMethod::factory()->create(['provider' => 'BCA']);

    $this->get(route('payment-methods.edit', $other))->assertForbidden();
    $this->put(route('payment-methods.update', $other), [
        'type' => 'bank',
        'provider' => 'Diubah',
        'account_name' => 'Diubah',
        'account_number' => '000',
    ])->assertForbidden();
    $this->delete(route('payment-methods.destroy', $other))->assertForbidden();

    expect($other->refresh()->provider)->toBe('BCA');
});

test('the last account stays while a batch is open', function () {
    $account = PaymentMethod::factory()->for($this->store)->create(['provider' => 'BCA']);
    Batch::factory()->open()->for($this->store)->create();

    $this->get(route('payment-methods.index'))
        ->assertSee('Buyers still pay you by transfer, so keep at least one account. Add another account before you delete this one.')
        ->assertDontSee('delete-payment-method-'.$account->id);

    $this->delete(route('payment-methods.destroy', $account))->assertForbidden();
    expect($account->fresh())->not->toBeNull();

    PaymentMethod::factory()->for($this->store)->create(['provider' => 'DANA']);

    $this->get(route('payment-methods.index'))->assertSee(['Delete BCA?', 'Delete DANA?']);
    $this->delete(route('payment-methods.destroy', $account))->assertRedirect(route('payment-methods.index'));
    expect($account->fresh())->toBeNull();
});

test('the last account stays while buyers of a closed batch still have something to pay', function () {
    $account = PaymentMethod::factory()->for($this->store)->create();
    $batch = Batch::factory()->closed()->for($this->store)->create();
    $order = Order::factory()->for($batch)->create();

    $this->delete(route('payment-methods.destroy', $account))->assertForbidden();

    $order->forceFill(['payment_status' => PaymentStatus::Paid])->save();

    $this->delete(route('payment-methods.destroy', $account))->assertRedirect(route('payment-methods.index'));
    expect($account->fresh())->toBeNull();
});

test('the last account stays while a paid order still gets its shipping fee', function () {
    $account = PaymentMethod::factory()->for($this->store)->create();
    $order = Order::factory()->for(Batch::factory()->closed()->for($this->store))->paid()->create(['shipping_fee' => null]);

    $this->delete(route('payment-methods.destroy', $account))->assertForbidden();

    $order->forceFill(['fulfillment_status' => FulfillmentStatus::Cancelled])->save();
    $this->delete(route('payment-methods.destroy', $account))->assertRedirect(route('payment-methods.index'));
});

test('the last account can be deleted when no batch is open', function () {
    $account = PaymentMethod::factory()->for($this->store)->create();
    Batch::factory()->open()->for($this->store)->create(['closes_at' => now()->subMinute()]);
    Batch::factory()->closed()->for($this->store)->create(['closes_at' => now()->addWeek()]);
    Batch::factory()->open()->create();

    $this->get(route('payment-methods.index'))->assertDontSee('keep at least one account');

    $this->delete(route('payment-methods.destroy', $account))->assertRedirect(route('payment-methods.index'));
    expect($account->fresh())->toBeNull();
});
