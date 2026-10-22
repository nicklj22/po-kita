<?php

use App\Models\User;
use Livewire\Livewire;

test('emails are saved in lowercase', function () {
    expect(User::factory()->create(['email' => 'Budi@Example.COM'])->email)->toBe('budi@example.com');
});

test('a seller who changes their email in mixed case can still log in', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', $user->name)
        ->set('email', 'Siti.Rahma@Mail.com')
        ->call('updateProfileInformation')
        ->assertHasNoErrors()
        ->assertSet('email', 'siti.rahma@mail.com');

    expect($user->refresh()->email)->toBe('siti.rahma@mail.com');

    auth()->logout();

    $this->post(route('login.store'), ['email' => 'SITI.RAHMA@mail.com', 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
});

test('an email that differs only in case is already taken', function () {
    User::factory()->create(['email' => 'siti@mail.com']);

    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.profile')
        ->set('name', 'Siti')
        ->set('email', 'Siti@Mail.com')
        ->call('updateProfileInformation')
        ->assertHasErrors(['email' => 'unique']);
});
