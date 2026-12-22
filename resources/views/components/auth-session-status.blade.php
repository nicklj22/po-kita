@props(['status'])

@if ($status)
    <div {{ $attributes->class('alert alert-success mb-0') }} role="status">{{ $status }}</div>
@endif
