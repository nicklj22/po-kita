<?php

namespace Tests\Feature\Settings;

use App\Models\Batch;
use App\Models\Order;
use App\Models\Report;
use App\Models\Store;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $this->actingAs($user = User::factory()->create());

        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_the_current_settings_tab_keeps_its_mark_after_a_save(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('profile.edit'))
            ->assertSee('aria-label="Settings" wire:ignore', false)
            ->assertSeeInOrder(['class="nav-link active"', 'aria-current="page"', 'Profile</a>'], false);
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $user->refresh();

        $this->assertEquals('Test User', $user->name);
        $this->assertEquals('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.profile')
            ->set('name', 'Test User')
            ->set('email', $user->email)
            ->call('updateProfileInformation');

        $response->assertHasNoErrors();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser');

        $response
            ->assertHasNoErrors()
            ->assertRedirect('/');

        $this->assertNull($user->fresh());
        $this->assertFalse(auth()->check());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'wrong-password')
            ->call('deleteUser');

        $response->assertHasErrors(['password']);

        $this->assertNotNull($user->fresh());
    }

    public function test_seller_with_orders_cannot_delete_their_account(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for(Batch::factory()->for(Store::factory()->for($user)))->create();

        $this->actingAs($user);

        $this->get(route('profile.edit'))
            ->assertSee('Your store has orders, so this account cannot be deleted')
            ->assertDontSee('data-test="delete-user-button"', false);

        Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasErrors(['account']);

        $this->assertNotNull($user->fresh());
        $this->assertNotNull($order->fresh());
        $this->assertTrue(auth()->check());
    }

    public function test_admin_cannot_delete_their_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin);

        $this->get(route('profile.edit'))
            ->assertSee('Admin accounts cannot be deleted')
            ->assertDontSee('data-test="delete-user-button"', false);

        Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasErrors(['account']);

        $this->assertNotNull($admin->fresh());
        $this->assertTrue(auth()->check());
    }

    public function test_seller_whose_batches_have_no_orders_can_delete_their_account(): void
    {
        $user = User::factory()->create();
        Batch::factory()->for(Store::factory()->for($user))->create();
        Order::factory()->create();

        $this->actingAs($user);

        $this->get(route('profile.edit'))->assertSee('data-test="delete-user-button"', false);

        Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasNoErrors();

        $this->assertNull($user->fresh());
    }

    public function test_seller_whose_store_was_reported_cannot_delete_their_account(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->for(Store::factory()->for($user))->create();

        $this->actingAs($user);

        $this->get(route('profile.edit'))
            ->assertSee('Your store has been reported, so this account cannot be deleted')
            ->assertDontSee('data-test="delete-user-button"', false);

        Livewire::test('pages::settings.delete-user-modal')
            ->set('password', 'password')
            ->call('deleteUser')
            ->assertHasErrors(['account']);

        $this->assertNotNull($user->fresh());
        $this->assertNotNull($report->fresh());
    }

    public function test_verification_emails_from_the_profile_page_are_limited(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $page = Livewire::actingAs($user)->test('pages::settings.profile');

        foreach (range(1, 6) as $n) {
            $page->call('resendVerificationNotification')->assertHasNoErrors();
        }

        $page->call('resendVerificationNotification')->assertHasErrors('email');
        Notification::assertSentToTimes($user, VerifyEmail::class, 6);

        $this->travel(61)->seconds();
        $page->call('resendVerificationNotification')->assertHasNoErrors();
    }
}
