<?php

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        // Admins come only from the seeder, which does not run again once users exist.
        if (Auth::user()->isAdmin()) {
            throw ValidationException::withMessages(['account' => __('Admin accounts cannot be deleted.')]);
        }

        if (Auth::user()->hasOrders()) {
            throw ValidationException::withMessages(['account' => __('Your store has orders, so this account cannot be deleted.')]);
        }

        // Reports go with the store, so an account that was reported stays for the admin.
        if (Auth::user()->hasReports()) {
            throw ValidationException::withMessages(['account' => __('Your store has been reported, so this account cannot be deleted.')]);
        }

        tap(Auth::user(), $logout(...))->delete();

        $this->redirect('/');
    }
}; ?>

{{-- Livewire leaves the outer element alone, because Bootstrap changes it when the modal opens. --}}
<div class="modal fade" id="confirm-user-deletion" tabindex="-1" aria-labelledby="confirm-user-deletion-title" aria-hidden="true" wire:ignore.self>
    <div class="modal-dialog modal-dialog-centered">
        <form wire:submit="deleteUser" class="modal-content">
            <div class="modal-body vstack gap-3">
                <h2 id="confirm-user-deletion-title" class="modal-title">{{ __('Are you sure you want to delete your account?') }}</h2>
                <p>{{ __('Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.') }}</p>

                <x-input wire:model="password" id="delete-password" :label="__('Password')" type="password" autocomplete="current-password" />

                @error('account')
                    <x-notice color="danger" icon="x-circle" :heading="$message" />
                @enderror
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-danger" data-test="confirm-delete-user-button">{{ __('Delete account') }}</button>
            </div>
        </form>
    </div>
</div>
