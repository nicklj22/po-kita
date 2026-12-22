<?php

use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public array $recoveryCodes = [];

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->loadRecoveryCodes();
    }

    /**
     * Generate new recovery codes for the user.
     */
    public function regenerateRecoveryCodes(GenerateNewRecoveryCodes $generateNewRecoveryCodes): void
    {
        $generateNewRecoveryCodes(auth()->user());

        $this->loadRecoveryCodes();
    }

    /**
     * Load the recovery codes for the user.
     */
    private function loadRecoveryCodes(): void
    {
        $user = auth()->user();

        if ($user->hasEnabledTwoFactorAuthentication() && $user->two_factor_recovery_codes) {
            try {
                $this->recoveryCodes = json_decode(decrypt($user->two_factor_recovery_codes), true);
            } catch (Exception) {
                $this->addError('recoveryCodes', 'Failed to load recovery codes');

                $this->recoveryCodes = [];
            }
        }
    }
}; ?>

<div class="vstack gap-3 align-items-start" wire:cloak x-data="{ shown: false }">
    <div>
        <h3>{{ __('2FA recovery codes') }}</h3>
        <p class="text-body-secondary">{{ __('Recovery codes let you regain access if you lose your 2FA device. Store them in a secure password manager.') }}</p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-light" x-on:click="shown = ! shown" x-bind:aria-expanded="shown" aria-controls="recovery-codes-section">
            <span x-show="! shown">{{ __('View recovery codes') }}</span>
            <span x-show="shown" x-cloak>{{ __('Hide recovery codes') }}</span>
        </button>

        @if (filled($recoveryCodes))
            <button type="button" class="btn btn-light" x-show="shown" x-cloak wire:click="regenerateRecoveryCodes">{{ __('Regenerate codes') }}</button>
        @endif
    </div>

    <div x-show="shown" x-cloak id="recovery-codes-section" class="vstack gap-3 w-100">
        @error('recoveryCodes')
            <x-notice color="danger" icon="x-circle" :heading="$message" />
        @enderror

        @if (filled($recoveryCodes))
            <ul class="row row-cols-1 row-cols-sm-2 g-2 list-unstyled font-monospace" aria-label="{{ __('Recovery codes') }}" wire:loading.class="opacity-50">
                @foreach ($recoveryCodes as $code)
                    <li class="col user-select-all">{{ $code }}</li>
                @endforeach
            </ul>
            <p class="small text-body-secondary">{{ __('Each recovery code can be used once to access your account and will be removed after use. If you need more, click Regenerate codes above.') }}</p>
        @endif
    </div>
</div>
