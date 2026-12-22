<?php

use App\Models\Batch;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderReady;

/**
 * Every string passed to __() or trans_choice() in the app's own code.
 *
 * @return list<string>
 */
function translatableStrings(): array
{
    $strings = [];

    foreach ([app_path(), resource_path('views'), base_path('routes'), base_path('bootstrap')] as $folder) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), 'cache')) {
                continue;
            }

            preg_match_all('/(?:__|trans_choice)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/', (string) file_get_contents($file->getPathname()), $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $strings[] = stripslashes($match[1] !== '' ? $match[1] : $match[2]);
            }
        }
    }

    return array_values(array_unique($strings));
}

/**
 * @return array<string, string>
 */
function indonesianStrings(): array
{
    return json_decode((string) file_get_contents(lang_path('id.json')), true, flags: JSON_THROW_ON_ERROR);
}

test('every text in the app has an Indonesian translation in lang/id.json', function () {
    expect(array_values(array_diff(translatableStrings(), array_keys(indonesianStrings()))))->toBe([]);
});

test('Indonesian translations use the same placeholders as the English text', function () {
    $placeholders = function (string $text): array {
        preg_match_all('/:[a-z]+|\{[a-z]+\}/i', $text, $matches);

        return collect($matches[0])->unique()->reject(fn (string $name) => $name === ':count')->sort()->values()->all();
    };

    $wrong = collect(indonesianStrings())->filter(fn (string $indonesian, string $english) => $placeholders($indonesian) !== $placeholders($english));

    expect($wrong->all())->toBe([]);
});

test('the browser language decides until one is chosen', function (string $header, string $language, string $text) {
    $this->get(route('home'), ['Accept-Language' => $header])
        ->assertSee('<html lang="'.$language.'"', false)
        ->assertSee($text, false);
})->with([
    'Indonesian phone' => ['id-ID,id;q=0.9,en;q=0.8', 'id', 'Terima pre-order dari <em>satu tautan.</em>'],
    'old Android code' => ['in-ID,in;q=0.9', 'id', 'Terima pre-order dari <em>satu tautan.</em>'],
    'English phone' => ['en-GB,en;q=0.9', 'en', 'Take pre-orders from <em>one link.</em>'],
    'unsupported language' => ['fr-FR,fr;q=0.9', 'en', 'Take pre-orders from <em>one link.</em>'],
]);

test('a link preview without a browser language uses the app default', function () {
    config(['app.locale' => 'id']);

    $this->get(route('home'), ['Accept-Language' => ''])->assertSee('<html lang="id"', false);
});

test('the chosen language is remembered and wins over the browser', function () {
    $this->from(route('home'))->post(route('locale.update'), ['locale' => 'id'])
        ->assertRedirect(route('home'))
        ->assertPlainCookie('locale', 'id');

    $this->withUnencryptedCookie('locale', 'id')->get(route('home'))->assertSee('Terima pre-order dari <em>satu tautan.</em>', false);
});

test('an unknown language is refused, and an unknown cookie is ignored', function () {
    $this->from(route('home'))->post(route('locale.update'), ['locale' => '../en'])->assertSessionHasErrors('locale');
    $this->withUnencryptedCookie('locale', '../en')->get(route('home'))->assertOk()->assertSee('<html lang="en"', false);
});

test('form errors are translated', function () {
    $this->withUnencryptedCookie('locale', 'id')->post(route('login.store'), ['email' => '', 'password' => ''])
        ->assertSessionHasErrors(['email' => 'email wajib diisi.']);
});

test('a seller keeps the chosen language for notifications', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('locale.update'), ['locale' => 'id']);

    expect($user->fresh()?->preferredLocale())->toBe('id');
});

test('buyer emails use the language the buyer ordered in', function () {
    app()->setLocale('id');
    $order = Order::factory()->for(Batch::factory()->open())->create(['customer_email' => 'rani@example.com']);
    app()->setLocale('en');

    expect($order->fresh()?->preferredLocale())->toBe('id');

    $order->notify(new OrderReady);

    $mail = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();

    expect($mail->getSubject())->toBe("Pesanan {$order->code} sudah siap")
        ->and($mail->getHtmlBody())->toContain('Penjual mengirim pesananmu setelah lunas.')
        ->and(app()->getLocale())->toBe('en');
});

test('a label inside a sentence keeps an abbreviation in capitals', function () {
    expect(label_in_sentence('Down payment'))->toBe('down payment')
        ->and(label_in_sentence('DP'))->toBe('DP');
});
