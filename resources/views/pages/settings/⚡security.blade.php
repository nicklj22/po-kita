<?php

use App\Concerns\PasswordValidationRules;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

new #[Title('Security settings')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;

    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        $this->dispatch('toast', text: __('Password updated.'));
    }

    /**
     * Load the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    /**
     * Show the delete confirmation modal.
     */
    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    /**
     * Delete the passkey.
     */
    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
    }

    /**
     * Close the delete confirmation modal.
     */
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }

    /**
     * Handle the two-factor authentication enabled event.
     */
    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;
    }
}; ?>

<section>
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('Update password')" :subheading="__('Ensure your account is using a long, random password to stay secure')">
        <form wire:submit="updatePassword" class="vstack gap-4">
            <x-input wire:model="current_password" :label="__('Current password')" type="password" required autocomplete="current-password" />
            <x-input
                wire:model="password"
                :label="__('New password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
           
            />
            <x-input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
           
            />

            <button type="submit" class="btn btn-primary align-self-start" data-test="update-password-button">{{ __('Save') }}</button>
        </form>

        @if ($canManageTwoFactor)
            <section class="vstack gap-3 border-top pt-4 align-items-start" wire:cloak>
                <div>
                    <h2>{{ __('Two-factor authentication') }}</h2>
                    <p class="text-body-secondary">{{ __('Manage your two-factor authentication settings') }}</p>
                </div>

                @if ($twoFactorEnabled)
                    <p>{{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}</p>

                    <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />

                    <button type="button" class="btn btn-danger" wire:click="disable">{{ __('Disable 2FA') }}</button>
                @else
                    <p>{{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}</p>

                    <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#two-factor-setup-modal" wire:click="$dispatch('start-two-factor-setup')">{{ __('Enable 2FA') }}</button>

                    <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                @endif
            </section>
        @endif

        @if ($canManagePasskeys)
            <section class="vstack gap-3 border-top pt-4" wire:cloak>
                <div>
                    <h2>{{ __('Passkeys') }}</h2>
                    <p class="text-body-secondary">{{ __('Manage your passkeys for passwordless sign-in') }}</p>
                </div>

                @if ($passkeys === [])
                    <x-notice icon="key" :heading="__('No passkeys yet')" :text="__('Add a passkey to sign in without a password')" />
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($passkeys as $passkey)
                            <li class="list-group-item d-flex align-items-center gap-3" wire:key="passkey-{{ $passkey['id'] }}">
                                <i class="bi bi-key fs-4" aria-hidden="true"></i>
                                <div class="flex-grow-1">
                                    <p class="fw-bold">
                                        {{ $passkey['name'] }}
                                        @if ($passkey['authenticator'])
                                            <x-status>{{ $passkey['authenticator'] }}</x-status>
                                        @endif
                                    </p>
                                    <p class="small text-body-secondary">
                                        {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                        @if ($passkey['last_used_at_diff'])
                                            / {{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                        @endif
                                    </p>
                                </div>
                                <button type="button" class="btn btn-light btn-round" wire:click="confirmDelete({{ $passkey['id'] }})" aria-label="{{ __('Remove passkey') }}: {{ $passkey['name'] }}">
                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <x-passkey-registration />
            </section>
        @endif
    </x-pages::settings.layout>

    {{-- $showDeleteModal in the component decides whether Bootstrap shows this modal. --}}
    <div
        class="modal fade"
        id="delete-passkey-modal"
        tabindex="-1"
        aria-labelledby="delete-passkey-title"
        aria-hidden="true"
        wire:ignore.self
        x-data
        x-init="$el.addEventListener('hidden.bs.modal', () => $wire.showDeleteModal && $wire.closeDeleteModal())"
        x-effect="bootstrap.Modal.getOrCreateInstance($el)[$wire.showDeleteModal ? 'show' : 'hide']()"
    >
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body vstack gap-3">
                    <h2 id="delete-passkey-title" class="modal-title">{{ __('Remove passkey') }}</h2>
                    <p>{{ __('Are you sure you want to remove the passkey ":name"? You will no longer be able to use it to sign in.', ['name' => $deletingPasskeyName]) }}</p>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-danger" wire:click="deletePasskey">{{ __('Remove passkey') }}</button>
                </div>
            </div>
        </div>
    </div>
</section>
