<x-layouts::public
    :title="$store->name"
    :description="__('Pre-orders from :store.', ['store' => $store->name])"
    :image="$store->logoUrl()"
>
    <div class="space-y-6">
        <div class="flex items-center gap-4">
            <flux:avatar size="xl" :src="$store->logoUrl()" :name="$store->name" />

            <div class="min-w-0 space-y-1">
                <flux:heading level="1" class="text-3xl! leading-tight! font-extrabold!">{{ $store->name }}</flux:heading>
                @if ($store->showsVerifiedBadge())
                    <flux:badge size="sm" color="green" icon="check-badge">{{ __('Verified') }}</flux:badge>
                @endif
            </div>
        </div>

        @if ($store->user->suspended_at !== null)
            <flux:callout icon="clock" :heading="__('This store is not taking orders right now.')" />
        @else
            <section class="space-y-3" aria-labelledby="batches-heading">
                <flux:heading size="lg" level="2" id="batches-heading">{{ __('Open POs') }}</flux:heading>

                @if ($batches->isEmpty())
                    <flux:callout icon="calendar" :heading="__('No open POs right now')" :text="__('Check back later for this store\'s next PO.')" />
                @else
                    <ul class="space-y-3">
                        @foreach ($batches as $batch)
                            <li>
                                <a href="{{ route('batches.public', $batch) }}" class="card group flex items-center gap-4 p-5 transition-colors hover:border-brand active:bg-zinc-100 dark:hover:border-brand dark:active:bg-zinc-700">
                                    <div class="min-w-0 flex-1">
                                    <flux:heading class="text-lg! font-bold!">{{ $batch->title }}</flux:heading>
                                    <flux:text class="mt-1">
                                        {{ $batch->opens_at->isFuture()
                                            ? __('Orders open :date', ['date' => datetime_wib($batch->opens_at)])
                                            : __('Orders close :date', ['date' => datetime_wib($batch->closes_at)]) }}
                                    </flux:text>
                                    </div>
                                    <flux:icon.chevron-right variant="mini" class="shrink-0 text-accent-content" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <flux:text>
            {{ __('Something wrong with this store?') }}
            <flux:link :href="route('stores.report', $store)" class="inline-flex min-h-11 items-center">{{ __('Report it') }}</flux:link>
        </flux:text>
    </div>
</x-layouts::public>
