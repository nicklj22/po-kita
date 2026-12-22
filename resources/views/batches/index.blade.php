@use('App\Enums\BatchStatus')

<x-layouts::app :title="__('Batches')">
    <div class="w-full max-w-3xl">
        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <flux:heading size="xl" level="1">{{ __('Batches') }}</flux:heading>
                <flux:subheading size="lg">{{ __('Each batch is one PO with its own link, deadline, and products.') }}</flux:subheading>
            </div>

            <flux:button variant="primary" icon="plus" class="h-11!" :href="route('batches.create')" wire:navigate>
                {{ __('New batch') }}
            </flux:button>
        </div>

        @if ($batches->isEmpty())
            <flux:callout icon="rectangle-stack" :heading="__('No batches yet')" :text="__('Create a batch, add its products, then open it and share the link with your buyers.')" />
        @else
            <div class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($batches as $batch)
                    <a href="{{ route('batches.show', $batch) }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 p-5 transition-colors first:rounded-t-2xl last:rounded-b-2xl hover:bg-zinc-50 dark:hover:bg-zinc-700/50" wire:navigate>
                        <div class="min-w-0 flex-1">
                            @php($status = $batch->displayStatus())
                            <div class="flex items-center gap-2">
                                <flux:heading class="truncate">{{ $batch->title }}</flux:heading>
                                <x-batch-status :status="$status" />
                            </div>
                            @if ($status === BatchStatus::Open || $status === BatchStatus::Draft)
                                <flux:text>
                                    {{ $batch->closes_at->isFuture()
                                        ? __('Closes :date', ['date' => datetime_wib($batch->closes_at)])
                                        : __('Closing time passed on :date', ['date' => datetime_wib($batch->closes_at)]) }}
                                </flux:text>
                            @endif
                        </div>

                        <flux:text class="tabular-nums">
                            {{ trans_choice(':count product|:count products', $batch->products_count) }} · {{ trans_choice(':count order|:count orders', $batch->orders_count) }}
                        </flux:text>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-layouts::app>
