<?php

use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public bool $requiresConfirmation;

    #[Locked]
    public string $qrCodeSvg = '';

    #[Locked]
    public string $manualSetupKey = '';

    public bool $showVerificationStep = false;

    public bool $setupComplete = false;

    #[Validate('required|string|size:6', onUpdate: false)]
    public string $code = '';

    /**
     * Mount the component.
     */
    public function mount(bool $requiresConfirmation): void
    {
        $this->requiresConfirmation = $requiresConfirmation;
    }

    #[On('start-two-factor-setup')]
    public function startTwoFactorSetup(): void
    {
        $enableTwoFactorAuthentication = app(EnableTwoFactorAuthentication::class);
        $enableTwoFactorAuthentication(auth()->user());

        $this->loadSetupData();
    }

    /**
     * Load the two-factor authentication setup data for the user.
     */
    private function loadSetupData(): void
    {
        $user = auth()->user()?->fresh();

        try {
            if (! $user || ! $user->two_factor_secret) {
                throw new Exception('Two-factor setup secret is not available.');
            }

            $this->qrCodeSvg = $user->twoFactorQrCodeSvg();
            $this->manualSetupKey = decrypt($user->two_factor_secret);
        } catch (Exception) {
            $this->addError('setupData', 'Failed to fetch setup data.');

            $this->reset('qrCodeSvg', 'manualSetupKey');
        }
    }

    /**
     * Show the two-factor verification step if necessary.
     */
    public function showVerificationIfNecessary(): void
    {
        if ($this->requiresConfirmation) {
            $this->showVerificationStep = true;

            $this->resetErrorBag();

            return;
        }

        $this->closeModal();
        $this->dispatch('two-factor-enabled');
    }

    /**
     * Confirm two-factor authentication for the user.
     */
    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirmTwoFactorAuthentication): void
    {
        $this->validate();

        $confirmTwoFactorAuthentication(auth()->user(), $this->code);

        $this->setupComplete = true;

        $this->closeModal();

        $this->dispatch('two-factor-enabled');
    }

    /**
     * Reset two-factor verification state.
     */
    public function resetVerification(): void
    {
        $this->reset('code', 'showVerificationStep');

        $this->resetErrorBag();
    }

    /**
     * Close the two-factor authentication modal.
     */
    public function closeModal(): void
    {
        $this->reset(
            'code',
            'manualSetupKey',
            'qrCodeSvg',
            'showVerificationStep',
            'setupComplete',
        );

        $this->resetErrorBag();
    }

    /**
     * Get the current modal configuration state.
     */
    #[Computed]
    public function modalConfig(): array
    {
        if ($this->setupComplete) {
            return [
                'title' => __('Two-factor authentication enabled'),
                'description' => __('Two-factor authentication is now enabled. Scan the QR code or enter the setup key in your authenticator app.'),
                'buttonText' => __('Close'),
            ];
        }

        if ($this->showVerificationStep) {
            return [
                'title' => __('Verify authentication code'),
                'description' => __('Enter the 6-digit code from your authenticator app.'),
                'buttonText' => __('Continue'),
            ];
        }

        return [
            'title' => __('Enable two-factor authentication'),
            'description' => __('To finish enabling two-factor authentication, scan the QR code or enter the setup key in your authenticator app.'),
            'buttonText' => __('Continue'),
        ];
    }
}; ?>

{{-- Turning on two-factor removes this modal from the page, so it closes itself first or Bootstrap's dark backdrop would stay. --}}
<div
    class="modal fade"
    id="two-factor-setup-modal"
    tabindex="-1"
    aria-labelledby="two-factor-setup-title"
    aria-hidden="true"
    wire:ignore.self
    x-data
    x-init="$el.addEventListener('hidden.bs.modal', () => $el.isConnected && $wire.closeModal())"
    x-on:two-factor-enabled.window="bootstrap.Modal.getInstance($el)?.hide()"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body vstack gap-3">
                <h2 id="two-factor-setup-title" class="modal-title">{{ $this->modalConfig['title'] }}</h2>
                <p>{{ $this->modalConfig['description'] }}</p>

                @if ($showVerificationStep)
                    <div x-data x-init="$nextTick(() => $el.querySelector('input').focus())">
                        <x-input
                            wire:model="code"
                            :label="__('Authentication code')"
                            class="form-control-code"
                            inputmode="numeric"
                            maxlength="6"
                            autocomplete="one-time-code"
                            wire:keydown.enter="confirmTwoFactor"
                       
                        />
                    </div>
                @else
                    @error('setupData')
                        <x-notice color="danger" icon="x-circle" :heading="$message" />
                    @enderror

                    <div class="d-flex justify-content-center">
                        @empty($qrCodeSvg)
                            <div class="spinner-border m-5" role="status"><span class="visually-hidden">{{ __('Loading') }}</span></div>
                        @else
                            {{-- White in both themes, or a phone cannot scan it. --}}
                            <div class="bg-white p-3 rounded">{!! $qrCodeSvg !!}</div>
                        @endempty
                    </div>

                    @if ($manualSetupKey !== '')
                        <div x-data="{ copied: false }">
                            <label for="setup-key" class="form-label">{{ __('or, enter the code manually') }}</label>
                            <div class="d-flex gap-2">
                                <input type="text" id="setup-key" x-ref="key" class="form-control font-monospace" value="{{ $manualSetupKey }}" readonly>
                                <x-copy-button copies="key" :label="__('Copy')" class="flex-shrink-0" />
                            </div>
                        </div>
                    @endif
                @endif
            </div>

            <div class="modal-footer border-0 pt-0">
                @if ($showVerificationStep)
                    <button type="button" class="btn btn-light" wire:click="resetVerification">{{ __('Back') }}</button>
                    <button type="button" class="btn btn-primary" wire:click="confirmTwoFactor" x-bind:disabled="$wire.code.length < 6">{{ __('Confirm') }}</button>
                @else
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-primary" wire:click="showVerificationIfNecessary" @disabled($errors->has('setupData') || $qrCodeSvg === '')>{{ $this->modalConfig['buttonText'] }}</button>
                @endif
            </div>
        </div>
    </div>
</div>
