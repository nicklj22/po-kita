@props(['status', 'label' => null])

@php
    $color = match ($status) {
        \App\Enums\PaymentStatus::DpPaid => 'warning',
        \App\Enums\PaymentStatus::Paid, \App\Enums\FulfillmentStatus::Shipped, \App\Enums\FulfillmentStatus::PickedUp, \App\Enums\FulfillmentStatus::Completed => 'success',
        \App\Enums\FulfillmentStatus::Cancelled => 'danger',
        default => 'light',
    };
@endphp

<x-status :color="$color" {{ $attributes }}>{{ $label ?? $status->label() }}</x-status>
