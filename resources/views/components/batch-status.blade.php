@props(['status'])

@php
    $color = match ($status) {
        \App\Enums\BatchStatus::Open => 'success',
        \App\Enums\BatchStatus::Fulfilling => 'warning',
        \App\Enums\BatchStatus::Cancelled => 'danger',
        default => 'light',
    };
@endphp

<x-status :color="$color" {{ $attributes }}>{{ $status->label() }}</x-status>
