@props(['status'])

@php
    $color = match ($status) {
        \App\Enums\BatchStatus::Open => 'green',
        \App\Enums\BatchStatus::Closed => 'yellow',
        \App\Enums\BatchStatus::Fulfilling => 'blue',
        \App\Enums\BatchStatus::Cancelled => 'red',
        default => 'zinc',
    };
@endphp

<flux:badge size="sm" :color="$color" {{ $attributes }}>{{ $status->label() }}</flux:badge>
