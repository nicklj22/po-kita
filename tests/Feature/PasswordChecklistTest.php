<?php

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

const STRICT_RULES = ['At least 12 characters', 'One uppercase letter', 'One lowercase letter', 'One number', 'One symbol (like ! or ?)'];

beforeEach(fn () => Password::defaults(fn () => Password::min(12)->mixedCase()->letters()->numbers()->symbols()));
afterEach(fn () => Password::defaults(null));

test('every page with a new password lists all the rules at once', function () {
    $this->get(route('register'))->assertOk()->assertSeeInOrder(STRICT_RULES);
    $this->get(route('password.reset', 'token'))->assertOk()->assertSeeInOrder(STRICT_RULES);

    $this->actingAs(User::factory()->create())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))->assertOk()->assertSeeInOrder(STRICT_RULES);
});

test('the list shows only the rules that apply', function () {
    Password::defaults(fn () => Password::min(8)->letters());

    $this->get(route('register'))
        ->assertSeeInOrder(['At least 8 characters', 'One letter'])
        ->assertDontSee(['One uppercase letter', 'One number', 'One symbol', 'data leak']);
});

test('the list says that leaked passwords are refused, because only the server can check that', function () {
    Password::defaults(fn () => Password::min(12)->uncompromised());

    $this->get(route('register'))->assertSee('A password that appeared in a data leak is refused');
});

test('the list ticks a password only when the server accepts it', function (string $password) {
    preg_match("/JSON\.parse\('(.+?)'\)/", $this->get(route('register'))->getContent(), $found);
    $rules = json_decode(json_decode('"'.$found[1].'"'), true);

    $ticked = collect($rules)->every(fn (array $rule) => preg_match("/{$rule['pattern']}/su", $password) === 1);

    expect($rules)->toHaveCount(5)
        ->and($ticked)->toBe(Validator::make(['password' => $password], ['password' => Password::default()])->passes());
})->with([
    'Titip-Rara-2026', 'titip-rara-2026', 'TITIP-RARA-2026', 'Titip-Rara-Kita', 'TitipRara20267', 'Titip-2026',
    'spaces count as symbols' => 'Titip Rara 2026', 'other alphabets' => 'Éàéàéàéàéà-٣', 'emoji are one character' => 'Aa1!😀😀😀😀',
]);
