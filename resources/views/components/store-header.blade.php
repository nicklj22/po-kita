@props(['store'])

<div class="d-flex flex-wrap align-items-center gap-2">
    <a href="{{ route('stores.public', $store) }}" class="link-tap gap-2 text-decoration-none">
        <x-store-avatar :store="$store" />
        {{ $store->name }}
    </a>

    @if ($store->showsVerifiedBadge())
        <x-status color="success"><i class="bi bi-patch-check-fill" aria-hidden="true"></i> {{ __('Verified') }}</x-status>
    @endif
</div>
