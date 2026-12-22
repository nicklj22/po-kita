@props(['status'])

@php
    $color = match ($status) {
        \App\Enums\PaymentStatus::DpPaid => 'warning',
        \App\Enums\PaymentStatus::Paid, \App\Enums\FulfillmentStatus::Shipped, \App\Enums\FulfillmentStatus::Completed => 'success',
        \App\Enums\FulfillmentStatus::Cancelled => 'danger',
        default => 'light',
    };
@endphp

<x-status :color="$color" {{ $attributes }}>{{ $status->label() }}</x-status>
