@props(['store'])

@if ($store->logoUrl())
    <img src="{{ $store->logoUrl() }}" alt="" {{ $attributes->class('avatar') }}>
@else
    <span {{ $attributes->class('avatar') }} aria-hidden="true">{{ Str::upper(Str::substr($store->name, 0, 1)) }}</span>
@endif
