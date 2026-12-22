<?php

use App\Models\Store;

test('the front page explains PO-Kita and offers log in and sign up', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<img src="'.asset('logo.svg').'" alt="'.config('app.name').'"', false)
        ->assertSee('<meta property="og:title" content="Take pre-orders from one link" />', false)
        ->assertSeeInOrder(['Take pre-orders from <em>one link.</em>', 'Orders made simple', 'PO-Kita keeps the recap', 'Log in', 'Create a seller account', 'How it works'], false)
        ->assertSeeInOrder(['Open a PO batch', 'Share the link', 'Check payment proofs'])
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('href="'.route('register').'"', false)
        ->assertDontSee(['Go to dashboard', "Let's get started", 'Deploy now', 'laravel.com']);
});

test('a logged-in seller is offered the dashboard instead', function () {
    $this->actingAs(Store::factory()->create()->user);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Go to dashboard')
        ->assertSee('href="'.route('dashboard').'"', false)
        ->assertDontSee('Create a seller account');
});

test('the front page has an example PO to try', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSeeInOrder(['Try a PO from both sides', 'nothing is sent or saved', 'What your buyer sees', 'Rp 250.000', 'Place example order', 'What you see'])
        ->assertSee('Quantity of Chocolate box');
});
