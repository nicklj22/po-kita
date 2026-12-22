<?php

use Livewire\Component;

new class extends Component {}; ?>

@php
    $user = auth()->user();
    $blocked = match (true) {
        $user->isAdmin() => __('Admin accounts cannot be deleted, because PO-Kita needs an admin to manage sellers and reports.'),
        $user->hasOrders() => __('Your store has orders, so this account cannot be deleted: buyers still need their order pages and payment records. To stop selling, close your open batches.'),
        $user->hasReports() => __('Your store has been reported, so this account cannot be deleted: the admin still needs the reports.'),
        default => null,
    };
@endphp

<section class="mt-10 space-y-6">
    <div class="relative mb-5">
        <flux:heading>{{ __('Delete account') }}</flux:heading>
        <flux:subheading>{{ $blocked ?? __('Delete your account and all of its resources') }}</flux:subheading>
    </div>

    @unless ($blocked)
        <flux:modal.trigger name="confirm-user-deletion">
            <flux:button variant="danger" class="h-11!" data-test="delete-user-button">
                {{ __('Delete account') }}
            </flux:button>
        </flux:modal.trigger>

        <livewire:pages::settings.delete-user-modal />
    @endunless
</section>
