<?php

use App\Models\Order;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->order = Order::factory()->create(['code' => 'K7Q3MX', 'customer_whatsapp' => '6281234567890']);
});

test('the order code and the last four digits lead back to the order', function (string $code) {
    $this->post(route('orders.lookup'), ['code' => $code, 'last_digits' => '7890'])
        ->assertRedirect(URL::signedRoute('orders.track', $this->order));
})->with(['as printed' => 'K7Q3MX', 'typed in lowercase' => 'k7q3mx', 'with a space' => ' k7q 3mx ']);

test('a wrong code and wrong digits get the same answer', function (string $code, string $digits) {
    $this->from(route('orders.lookup'))->post(route('orders.lookup'), ['code' => $code, 'last_digits' => $digits])
        ->assertRedirect(route('orders.lookup'))
        ->assertSessionHasErrors(['code' => 'No order matches this code and number. Check both, then try again.']);
})->with(['wrong digits' => ['K7Q3MX', '0000'], 'unknown code' => ['ZZZZZZ', '7890']]);

test('the last four digits cannot be guessed', function () {
    foreach (range(1, 10) as $try) {
        $this->travel(5)->seconds();
        $this->post(route('orders.lookup'), ['code' => 'K7Q3MX', 'last_digits' => sprintf('%04d', $try)])->assertSessionHasErrors('code');
    }

    $this->post(route('orders.lookup'), ['code' => 'K7Q3MX', 'last_digits' => '7890'])
        ->assertSessionHasErrors(['code' => 'Too many wrong tries for this order code. Try again in an hour, or ask the seller for your order link.']);

    $this->travel(61)->minutes();
    $this->post(route('orders.lookup'), ['code' => 'K7Q3MX', 'last_digits' => '7890'])->assertSessionHasNoErrors();
});

test('a buyer who opens the order often is not locked out', function () {
    foreach (range(1, 12) as $try) {
        $this->travel(5)->seconds();
        $this->post(route('orders.lookup'), ['code' => 'K7Q3MX', 'last_digits' => '7890'])->assertSessionHasNoErrors();
    }
});

test('one network cannot try many codes quickly', function () {
    foreach (range(1, 20) as $try) {
        $this->post(route('orders.lookup'), ['code' => "AAAA{$try}", 'last_digits' => '7890']);
    }

    $this->post(route('orders.lookup'), ['code' => 'K7Q3MX', 'last_digits' => '7890'])
        ->assertSessionHasErrors(['code' => 'Too many tries from this network. Wait a minute, then try again.']);
});

test('the digits must be four numbers', function (mixed $digits) {
    $this->post(route('orders.lookup'), ['code' => 'K7Q3MX', 'last_digits' => $digits])->assertSessionHasErrors('last_digits');
})->with(['', '789', '67890', 'abcd']);

test('public pages link to the lookup page', function () {
    $this->order->batch->forceFill(['status' => 'open'])->save();

    $this->get(route('batches.public', $this->order->batch))->assertSee(route('orders.lookup'), false);
    $this->get(route('orders.lookup'))->assertOk()->assertSee('Find your order');
});
