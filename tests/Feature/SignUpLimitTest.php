<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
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
