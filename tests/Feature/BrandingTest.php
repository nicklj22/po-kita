<?php

use App\Models\Store;

// The first path of the starter kit's Laravel mark.
const LARAVEL_MARK = 'M17.2 5.633';

test('the sign-in pages show the PO-Kita logo', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<img src="'.asset('logo.svg').'" alt="'.config('app.name').'"', false)
        ->assertDontSee(LARAVEL_MARK);
});

test('the app shows the PO-Kita mark and browser icons', function () {
    $this->actingAs(Store::factory()->create()->user);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('src="'.asset('logo-mark.svg').'"', false)
        ->assertSee('<link rel="icon" href="/logo-mark.svg" type="image/svg+xml">', false)
        ->assertDontSee(LARAVEL_MARK);

    foreach (['logo.svg', 'logo-mark.svg', 'favicon.ico', 'apple-touch-icon.png'] as $file) {
        expect(public_path($file))->toBeFile();
    }
});
