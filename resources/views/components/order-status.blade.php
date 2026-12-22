@props(['status', 'label' => null])

@php
    $color = match ($status) {
        \App\Enums\PaymentStatus::DpPaid => 'blue',
        \App\Enums\PaymentStatus::Paid, \App\Enums\FulfillmentStatus::Completed => 'green',
        \App\Enums\FulfillmentStatus::Cancelled => 'red',
        default => 'zinc',
    };
@endphp

<flux:badge size="sm" :color="$color" {{ $attributes }}>{{ $label ?? $status->label() }}</flux:badge>
