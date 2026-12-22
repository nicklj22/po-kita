@use('App\Enums\BatchStatus')
@use('App\Enums\DpType')
@use('Carbon\CarbonInterface')

@php
    $store = $batch->store;
    $description = $batch->status === BatchStatus::Open && $batch->closes_at->isFuture()
        ? __('Pre-order from :store. Orders close :date.', ['store' => $store->name, 'date' => datetime_wib($batch->closes_at)])
        : __('Pre-order from :store.', ['store' => $store->name]);

    $notice = match (true) {
        $batch->status === BatchStatus::Draft, $batch->isAcceptingOrders() => null,
        $store->user->suspended_at !== null => __('This store is not taking orders right now.'),
        $batch->status === BatchStatus::Cancelled => __('This PO was cancelled.'),
        $batch->status === BatchStatus::Open && $batch->opens_at->isFuture() => __('Orders open :date.', ['date' => datetime_wib($batch->opens_at)]),
        default => __('This PO is no longer taking orders.'),
    };

    $downPayment = match ($batch->dp_type) {
        DpType::None => null,
        DpType::Percent => __('Pay a :value% down payment when you order, and the rest when your order is ready.', ['value' => $batch->dp_value]),
        DpType::Fixed => __('Pay a :amount down payment when you order, and the rest when your order is ready.', ['amount' => rupiah($batch->dp_value)]),
    };

    $delivery = array_filter([
        ! $batch->allow_shipping ? null : ($batch->flat_shipping_fee === null
            ? __('Shipped to you. The seller adds the shipping fee when your order is ready.')
            : ($batch->flat_shipping_fee === 0 ? __('Shipped to you for free.') : __('Shipped to you for :fee per order.', ['fee' => rupiah($batch->flat_shipping_fee)]))),
        $batch->allow_pickup ? __('Pick it up: :place.', ['place' => rtrim($batch->pickup_location ?? '', '.')]) : null,
    ]);
@endphp

<x-layouts::public
    :title="$batch->title"
    :description="$description"
    wide
    :image="$batch->products->first(fn ($product) => $product->image_path !== null)?->imageUrl() ?? $store->logoUrl()"
>
    <div class="space-y-6">
        <div class="space-y-3">
            <x-store-header :store="$store" />

            <flux:heading level="1" class="text-3xl! leading-tight! font-extrabold! sm:text-4xl!">{{ $batch->title }}</flux:heading>

            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:gap-x-6">
                @if ($batch->closes_at->isFuture() && in_array($batch->status, [BatchStatus::Draft, BatchStatus::Open], true))
                    <p class="flex items-start gap-2 text-zinc-600 dark:text-zinc-300">
                        <flux:icon.clock variant="mini" class="mt-0.5 shrink-0 text-accent-content" />
                        <span>
                            @if ($batch->isAcceptingOrders())
                                <strong class="font-semibold text-zinc-800 dark:text-white">{{ __('Closes in :time.', ['time' => $batch->closes_at->diffForHumans(['syntax' => CarbonInterface::DIFF_ABSOLUTE, 'skip' => ['month', 'week']])]) }}</strong>
                            @endif
                            {{ __('Orders close :date.', ['date' => datetime_wib($batch->closes_at)]) }}
                        </span>
                    </p>
                @endif
                @if ($downPayment)
                    <p class="flex items-start gap-2 text-zinc-600 dark:text-zinc-300">
                        <flux:icon.banknotes variant="mini" class="mt-0.5 shrink-0 text-accent-content" />
                        <span>{{ $downPayment }}</span>
                    </p>
                @endif
                <p class="flex items-start gap-2 text-zinc-600 dark:text-zinc-300">
                    <flux:icon.truck variant="mini" class="mt-0.5 shrink-0 text-accent-content" />
                    <span>{{ implode(' ', $delivery) }}</span>
                </p>
            </div>
        </div>

        @if ($batch->status === BatchStatus::Draft)
            <flux:callout icon="eye" :heading="__('Preview')" :text="__('This batch is a draft. Only you can see this page until you open it.')" />
        @elseif ($notice)
            <flux:callout icon="clock" :heading="$notice" />
        @endif

        <livewire:batch-cart :batch="$batch" />

        @if ($batch->status !== BatchStatus::Draft)
            <flux:text>
                {{ __('Something wrong with this PO?') }}
                <flux:link :href="route('stores.report', ['store' => $store, 'batch' => $batch->slug])" class="inline-flex min-h-11 items-center">{{ __('Report it') }}</flux:link>
            </flux:text>
        @endif
    </div>
</x-layouts::public>
