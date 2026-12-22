<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

function signUpFrom(string $ip, string $email, string $password = 'password'): TestResponse
{
    $response = test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('register.store'), [
        'name' => 'New Seller',
        'email' => $email,
        'password' => $password,
        'password_confirmation' => $password,
    ]);

    // Sign-up logs the new seller in, so log out to sign up again from the same browser.
    Auth::logout();

    return $response;
}

test('one IP address can create five accounts an hour', function () {
    foreach (range(1, 5) as $n) {
        signUpFrom('203.0.113.5', "seller{$n}@example.com")->assertRedirect(route('dashboard'));
    }

    signUpFrom('203.0.113.5', 'seller6@example.com')
        ->assertRedirect()
        ->assertSessionHasErrors(['email' => 'Too many new accounts from this network. Try again later.']);

    expect(User::where('email', 'seller6@example.com')->exists())->toBeFalse()
        ->and(session()->getOldInput('email'))->toBe('seller6@example.com')
        ->and(session()->getOldInput('password'))->toBeNull();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
        ->from(route('register'))
        ->followingRedirects()
        ->post(route('register.store'), ['name' => 'New Seller', 'email' => 'seller6@example.com', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertSee('Too many new accounts from this network. Try again later.')
        ->assertSee('value="seller6@example.com"', false);

    signUpFrom('198.51.100.7', 'other@example.com')->assertRedirect(route('dashboard'));

    $this->travel(61)->minutes();

    signUpFrom('203.0.113.5', 'seller6@example.com')->assertRedirect(route('dashboard'));
});

test('sign-ups sent back with a mistake do not count toward the limit', function () {
    foreach (range(1, 6) as $n) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->post(route('register.store'), ['name' => 'New Seller', 'email' => 'not-an-email', 'password' => 'password', 'password_confirmation' => 'different'])
            ->assertSessionHasErrors('email');
    }

    foreach (range(1, 5) as $n) {
        signUpFrom('203.0.113.5', "seller{$n}@example.com")->assertRedirect(route('dashboard'));
    }

    expect(User::count())->toBe(5);
});

test('sign-ups sent at the same moment are counted before the account exists', function () {
    // The count the sixth of six simultaneous requests finds: all five others are counted, none has an account yet.
    foreach (range(1, 5) as $n) {
        RateLimiter::hit('sign-up:203.0.113.5', 3600);
    }

    signUpFrom('203.0.113.5', 'seller6@example.com')->assertSessionHasErrors('email');

    expect(User::count())->toBe(0);
});

test('a sign-up still works when the verification email cannot be sent', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

    signUpFrom('203.0.113.5', 'seller@example.com')->assertRedirect(route('dashboard'));

    expect(User::where('email', 'seller@example.com')->exists())->toBeTrue();
});
