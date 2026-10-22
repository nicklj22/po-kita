<?php

use App\Enums\Role;
use App\Models\Store;
use App\Models\User;

test('registration creates a seller even when the form asks for admin', function () {
    $this->post(route('register.store'), [
        'name' => 'New Seller',
        'email' => 'new@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'admin',
    ]);

    expect(User::where('email', 'new@example.com')->sole()->role)->toBe(Role::Seller);
});

test('a seller without a store is sent to store setup', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertRedirect(route('store.edit'));
    $this->get(route('payment-methods.index'))->assertRedirect(route('store.edit'));
    $this->get(route('store.edit'))->assertOk()->assertSee('Set up your store');
});

test('a seller with a store sees the dashboard', function () {
    $this->actingAs(Store::factory()->create()->user);

    $this->get(route('dashboard'))->assertOk();
});

test('an admin is sent from the dashboard to the admin area', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
    $this->get(route('admin.dashboard'))->assertOk();
});

test('sellers cannot open admin routes', function () {
    $this->actingAs(Store::factory()->create()->user);

    $this->get(route('admin.dashboard'))->assertForbidden();
});

test('admins cannot open seller routes', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('store.edit'))->assertForbidden();
    $this->get(route('payment-methods.index'))->assertForbidden();
});

test('a suspended user is logged out and blocked', function () {
    $this->actingAs(Store::factory()->for(User::factory()->suspended())->create()->user);

    $this->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => 'This account has been suspended.']);

    $this->assertGuest();
});

test('a suspended user cannot log in', function () {
    $user = User::factory()->suspended()->create();

    $this->followingRedirects()
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSee('This account has been suspended.');

    $this->assertGuest();
});
