<?php

use App\Models\Store;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

test('a seller can set up a store with a logo', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('store.update'), [
            'name' => 'Jastip Korea',
            'slug' => '',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])
        ->assertRedirect(route('payment-methods.index'));

    $store = $user->refresh()->store;

    expect($store)
        ->name->toBe('Jastip Korea')
        ->slug->toBe('jastip-korea');
    Storage::disk('public')->assertExists($store->logo_path);
});

test('a new logo replaces the old file', function () {
    $store = Store::factory()->create(['logo_path' => UploadedFile::fake()->image('old.png')->store('logos', 'public')]);
    $oldLogo = $store->logo_path;

    $this->actingAs($store->user)
        ->put(route('store.update'), [
            'name' => $store->name,
            'slug' => $store->slug,
            'logo' => UploadedFile::fake()->image('new.png'),
        ])
        ->assertRedirect(route('store.edit'));

    Storage::disk('public')->assertMissing($oldLogo);
    Storage::disk('public')->assertExists($store->refresh()->logo_path);
});

test('the store link is turned into a slug and must be unique', function () {
    Store::factory()->create(['slug' => 'jastip-demo']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('store.update'), ['name' => 'Toko Saya', 'slug' => 'Jastip Demo!'])
        ->assertSessionHasErrors(['slug' => 'The store link has already been taken.']);

    $this->actingAs($user)
        ->put(route('store.update'), ['name' => 'Toko Saya', 'slug' => 'Toko Saya Keren'])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->store->slug)->toBe('toko-saya-keren');
});

test('the logo must be an image of at most 2 MB', function (UploadedFile $file) {
    $this->actingAs(User::factory()->create())
        ->put(route('store.update'), ['name' => 'Toko Saya', 'logo' => $file])
        ->assertSessionHasErrors('logo');
})->with([
    'not an image' => fn () => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
    'too large' => fn () => UploadedFile::fake()->image('logo.png')->size(2049),
]);

test('a seller cannot edit another seller\'s store', function () {
    $other = Store::factory()->create(['name' => 'Toko Lain']);
    $seller = Store::factory()->create();

    $this->actingAs($seller->user)
        ->put(route('store.update'), [
            'name' => 'Diambil Alih',
            'slug' => 'diambil-alih',
            'user_id' => $other->user_id,
            'id' => $other->id,
        ])
        ->assertRedirect(route('store.edit'));

    expect($other->refresh()->name)->toBe('Toko Lain')
        ->and($seller->refresh()->name)->toBe('Diambil Alih');
});

test('the store link field warns that changing it breaks shared links', function () {
    $store = Store::factory()->create(['slug' => 'jastip-demo']);

    $this->actingAs($store->user)
        ->get(route('store.edit'))
        ->assertSee('Your store page is at '.route('stores.public', $store).'. Changing it breaks links you already shared.');
});
