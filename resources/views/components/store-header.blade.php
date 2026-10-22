@props(['store'])

<div class="flex flex-wrap items-center gap-x-3 gap-y-2">
    <a href="{{ route('stores.public', $store) }}" class="flex min-h-11 items-center gap-3 rounded-lg hover:underline">
        <flux:avatar size="sm" :src="$store->logoUrl()" :name="$store->name" />
        <span class="font-medium text-zinc-800 dark:text-white">{{ $store->name }}</span>
    </a>

    @if ($store->showsVerifiedBadge())
        <flux:badge size="sm" color="green" icon="check-badge">{{ __('Verified') }}</flux:badge>
    @endif
</div>
