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

<section class="vstack gap-3 border-top pt-4 align-items-start">
    <div>
        <h2>{{ __('Delete account') }}</h2>
        <p class="text-body-secondary">{{ $blocked ?? __('Delete your account and all of its resources') }}</p>
    </div>

    @unless ($blocked)
        <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#confirm-user-deletion" data-test="delete-user-button">
            {{ __('Delete account') }}
        </button>

        <livewire:pages::settings.delete-user-modal />
    @endunless
</section>
