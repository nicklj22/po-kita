<x-layouts::public
    :title="$store->name"
    :description="__('Pre-orders from :store.', ['store' => $store->name])"
    :image="$store->logoUrl()"
>
    <div class="space-y-6">
        <div class="flex items-center gap-4">
            <flux:avatar size="lg" :src="$store->logoUrl()" :name="$store->name" />

            <div class="min-w-0 space-y-1">
                <flux:heading size="xl" level="1">{{ $store->name }}</flux:heading>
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
                    <ul class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700 dark:bg-zinc-800">
                        @foreach ($batches as $batch)
                            <li class="first:*:rounded-t-xl last:*:rounded-b-xl">
                                <a href="{{ route('batches.public', $batch) }}" class="block p-4 hover:bg-zinc-50 active:bg-zinc-100 dark:hover:bg-zinc-700/50 dark:active:bg-zinc-700">
                                    <flux:heading>{{ $batch->title }}</flux:heading>
                                    <flux:text class="mt-1">
                                        {{ $batch->opens_at->isFuture()
                                            ? __('Orders open :date', ['date' => datetime_wib($batch->opens_at)])
                                            : __('Orders close :date', ['date' => datetime_wib($batch->closes_at)]) }}
                                    </flux:text>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif
    </div>
</x-layouts::public>
