<?php

use App\Enums\LoginType;
use App\Models\LoginRecord;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

const IPHONE_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';
const WINDOWS_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

function recordLogin(User $user, string $ip, string $agent = WINDOWS_CHROME, LoginType $type = LoginType::LogIn): LoginRecord
{
    return $user->loginRecords()->create(['email' => $user->email, 'type' => $type, 'ip_address' => $ip, 'user_agent' => $agent]);
}

test('a login is saved with the IP address and browser it came from', function () {
    $user = User::factory()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5', 'HTTP_USER_AGENT' => IPHONE_SAFARI])
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $record = $user->loginRecords()->sole();

    expect($record->type)->toBe(LoginType::LogIn)
        ->and($record->ip_address)->toBe('203.0.113.5')
        ->and($record->user_agent)->toBe(IPHONE_SAFARI)
        ->and($record->created_at?->toDateTimeString())->toBe(now()->toDateTimeString());
});

test('a sign-up is saved once, as a sign-up', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7', 'HTTP_USER_AGENT' => WINDOWS_CHROME])
        ->post(route('register.store'), [
            'name' => 'New Seller',
            'email' => 'new@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])
        ->assertRedirect(route('dashboard'));

    $record = LoginRecord::sole();

    expect($record->user->email)->toBe('new@example.com')
        ->and($record->type)->toBe(LoginType::SignUp)
        ->and($record->ip_address)->toBe('198.51.100.7');
});

test('a wrong password saves nothing', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');

    expect(LoginRecord::count())->toBe(0);
});

test('with two-factor on, the login is saved only after the code is accepted', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    expect(LoginRecord::count())->toBe(0);

    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
        ->assertRedirect(route('dashboard'));

    expect($user->loginRecords()->sole()->type)->toBe(LoginType::LogIn);
});

test('the login history of a deleted account stays, with its email', function () {
    $user = User::factory()->create(['email' => 'gone@example.com']);
    recordLogin($user, '203.0.113.5');

    $user->delete();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.logins.index', ['ip' => '203.0.113.5']))
        ->assertOk()
        ->assertSee(['Deleted account', 'gone@example.com']);
});

test('a suspended seller trying to log in is not recorded as a login', function () {
    $user = User::factory()->suspended()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    expect(LoginRecord::count())->toBe(0);
});

test('coming back with a remember-me cookie is not recorded as another login', function () {
    $user = User::factory()->create();
    $login = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);
    $cookie = $login->getCookie(Auth::guard('web')->getRecallerName());

    expect($user->loginRecords()->count())->toBe(1);

    session()->flush();
    Auth::forgetGuards();

    $this->withCookie($cookie->getName(), $cookie->getValue())->get(route('store.edit'))->assertOk();

    expect(Auth::guard('web')->viaRemember())->toBeTrue()
        ->and($user->loginRecords()->count())->toBe(1);
});

test('the browser description becomes a short device name', function (?string $agent, string $device) {
    expect((new LoginRecord(['user_agent' => $agent]))->device())->toBe($device);
})->with([
    'Safari on iPhone' => [IPHONE_SAFARI, 'Safari on iPhone'],
    'Chrome on Windows' => [WINDOWS_CHROME, 'Chrome on Windows'],
    'Chrome on Android' => ['Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36', 'Chrome on Android'],
    'Samsung Internet' => ['Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36', 'Samsung Internet on Android'],
    'Edge on Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0', 'Edge on Windows'],
    'Firefox on Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14.7; rv:132.0) Gecko/20100101 Firefox/132.0', 'Firefox on Mac'],
    'Safari on Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15', 'Safari on Mac'],
    'Instagram on iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 357.0.0.25.101', 'Instagram on iPhone'],
    'system only' => ['curl/8.7.1 (Linux)', 'Linux'],
    'unknown' => ['curl/8.7.1', 'Unknown device'],
    'missing' => [null, 'Unknown device'],
]);

test('only admins see the login history', function () {
    $this->get(route('admin.logins.index'))->assertRedirect(route('login'));

    $this->actingAs(Store::factory()->create()->user)
        ->get(route('admin.logins.index'))
        ->assertForbidden();
});

test('the admin sees every sign-up and login, newest first', function () {
    $admin = User::factory()->admin()->create(['name' => 'Site Admin']);
    $seller = User::factory()->create(['name' => 'Rina Seller', 'email' => 'rina@example.com']);

    recordLogin($seller, '198.51.100.7', WINDOWS_CHROME, LoginType::SignUp);
    $this->travel(5)->minutes();
    recordLogin($seller, '203.0.113.5', IPHONE_SAFARI);
    recordLogin($admin, '192.0.2.10');

    $this->actingAs($admin)
        ->get(route('admin.logins.index'))
        ->assertOk()
        ->assertSee(route('admin.logins.index'), false)
        ->assertSeeInOrder([
            'Site Admin', 'Admin', 'Logged in', 'Chrome on Windows', 'IP 192.0.2.10',
            'Rina Seller', 'rina@example.com', 'Logged in', 'Safari on iPhone', 'IP 203.0.113.5',
            'Rina Seller', 'Signed up', 'Chrome on Windows', 'IP 198.51.100.7',
        ])
        ->assertSee('title="'.e(IPHONE_SAFARI).'"', false)
        ->assertSee(datetime_wib(now()))
        ->assertSee('href="'.route('admin.logins.index', ['user' => $seller]).'"', false)
        ->assertSee('href="'.route('admin.logins.index', ['ip' => '203.0.113.5']).'"', false)
        ->assertDontSee('Show everyone');
});

test('the admin can show one account or one IP address only', function () {
    $admin = User::factory()->admin()->create();
    $rina = User::factory()->create(['name' => 'Rina Seller', 'email' => 'rina@example.com']);
    $budi = User::factory()->create(['name' => 'Budi Seller', 'email' => 'budi@example.com']);

    recordLogin($rina, '203.0.113.5');
    recordLogin($budi, '203.0.113.5');
    recordLogin($budi, '203.0.113.50');

    $this->actingAs($admin)
        ->get(route('admin.logins.index', ['user' => $budi]))
        ->assertOk()
        ->assertSee('Showing Budi Seller (budi@example.com) only')
        ->assertSee('IP 203.0.113.50')
        ->assertDontSee('rina@example.com')
        ->assertSee('Show everyone');

    $this->get(route('admin.logins.index', ['ip' => '203.0.113.5']))
        ->assertOk()
        ->assertSee('Showing IP address 203.0.113.5 only')
        ->assertSee(['rina@example.com', 'budi@example.com'])
        ->assertDontSee('IP 203.0.113.50');
});

test('the login history says when nothing is recorded', function () {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->create();

    $this->actingAs($admin)
        ->get(route('admin.logins.index'))
        ->assertSee('No logins recorded yet');

    $this->get(route('admin.logins.index', ['user' => $seller]))
        ->assertSee('No logins recorded for this account')
        ->assertSee('Show everyone');

    $this->get(route('admin.logins.index', ['ip' => '203.0.113.5']))->assertSee('No logins recorded for this IP address');
    $this->get(route('admin.logins.index', ['user' => 999999]))->assertNotFound();
});

test('each seller on the sellers page links to their login history', function () {
    $seller = Store::factory()->create()->user;

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.sellers.index'))
        ->assertSee('href="'.route('admin.logins.index', ['user' => $seller]).'"', false);
});
