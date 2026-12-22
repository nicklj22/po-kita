@use('App\Enums\FulfillmentStatus')
@use('App\Enums\PaymentStatus')

@php
    $activeFilters = array_filter($filters, fn ($value) => filled($value));
    $pageIds = $orders->getCollection()->map(fn ($order) => (string) $order->id)->values();
    $skipped = session('skipped', []);
@endphp

<x-layouts::app :title="__('Orders · :title', ['title' => $batch->title])">
    <div class="w-full max-w-5xl space-y-6">
        <div class="space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="xl" level="1">{{ $batch->title }}</flux:heading>
                <x-batch-status :status="$batch->displayStatus()" />
            </div>

            <x-batch-nav :batch="$batch" />
        </div>

        @if (session('status'))
            <flux:callout icon="check-circle" :heading="session('status')" />
        @endif

        @if ($skipped !== [])
            <flux:callout icon="exclamation-triangle" :heading="trans_choice('{1} 1 order was not moved|[2,*] :count orders were not moved', count($skipped))">
                <flux:callout.text>
                    <ul class="space-y-1">
                        @foreach ($skipped as $order)
                            <li><span class="font-medium">{{ $order['code'] }}</span>: {{ $order['reason'] }}</li>
                        @endforeach
                    </ul>
                </flux:callout.text>
            </flux:callout>
        @endif

        @if ($errors->any())
            <flux:callout variant="danger" icon="x-circle" :heading="$errors->first()" />
        @endif

        @if (! $hasOrders)
            <flux:callout icon="shopping-bag" :heading="__('No orders yet')" :text="__('Orders show up here as soon as buyers check out through the batch link.')" />
        @else
            <form method="GET" action="{{ route('batches.orders.index', $batch) }}" role="search" class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_12rem_12rem_auto]">
                <flux:input type="search" name="search" :label="__('Search')" :value="$filters['search'] ?? ''" :placeholder="__('Order code, name, or WhatsApp')" class="sm:col-span-2 lg:col-span-1" />

                <flux:select name="payment" :label="__('Payment')">
                    <flux:select.option value="">{{ __('Any payment') }}</flux:select.option>
                    @foreach (PaymentStatus::cases() as $status)
                        <flux:select.option :value="$status->value" :selected="($filters['payment'] ?? null) === $status->value">{{ $status->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select name="fulfillment" :label="__('Fulfilment')">
                    <flux:select.option value="">{{ __('Any fulfilment') }}</flux:select.option>
                    @foreach (FulfillmentStatus::cases() as $status)
                        <flux:select.option :value="$status->value" :selected="($filters['fulfillment'] ?? null) === $status->value">{{ $status->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <div class="flex gap-2 sm:col-span-2 lg:col-span-1">
                    <flux:button type="submit" class="h-11!">{{ __('Filter') }}</flux:button>
                    @if ($activeFilters !== [])
                        <flux:button variant="ghost" class="h-11!" :href="route('batches.orders.index', $batch)" wire:navigate>{{ __('Clear') }}</flux:button>
                    @endif
                </div>
            </form>

            @if ($orders->total() > 0)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <flux:text>
                        {{ $activeFilters === []
                            ? trans_choice('{1} 1 order|[2,*] :count orders', $orders->total())
                            : trans_choice('{1} 1 order matches these filters|[2,*] :count orders match these filters', $orders->total()) }}
                    </flux:text>

                    <div class="flex flex-wrap gap-2 sm:ms-auto">
                        <flux:button icon="arrow-down-tray" class="h-11!" :href="route('batches.export', ['batch' => $batch, 'report' => 'orders', 'format' => 'xlsx'] + $activeFilters)">{{ __('Excel') }}</flux:button>
                        <flux:button icon="arrow-down-tray" class="h-11!" :href="route('batches.export', ['batch' => $batch, 'report' => 'orders', 'format' => 'pdf'] + $activeFilters)">{{ __('PDF') }}</flux:button>
                        <flux:button icon="printer" class="h-11!" :href="route('batches.export', ['batch' => $batch, 'report' => 'labels', 'format' => 'pdf'] + $activeFilters)">{{ __('Shipping labels') }}</flux:button>
                    </div>
                </div>
            @endif

            @if ($orders->isEmpty())
                <flux:callout icon="magnifying-glass" :heading="__('No orders match these filters')" :text="__('Try another search or set a filter back to Any.')" />
            @else
                <form
                    method="POST"
                    action="{{ route('batches.orders.status', $batch) }}"
                    class="space-y-3"
                    x-data="{ selected: [], ids: @js($pageIds) }"
                >
                    @csrf
                    @method('PATCH')

                    <div class="flex flex-wrap items-end gap-3 card p-3">
                        <label class="flex h-11 items-center gap-3 pe-2">
                            <input
                                type="checkbox"
                                class="size-5 accent-zinc-800 dark:accent-white"
                                x-bind:checked="selected.length === ids.length"
                                x-on:change="selected = $event.target.checked ? [...ids] : []"
                            >
                            <span class="text-sm font-medium text-zinc-800 dark:text-white">{{ __('Select all on this page') }}</span>
                        </label>

                        <flux:text class="h-11 content-center tabular-nums" aria-live="polite" x-text="selected.length === 1 ? @js(__('1 selected')) : @js(__(':count selected')).replace(':count', selected.length)">{{ __(':count selected', ['count' => 0]) }}</flux:text>

                        <div class="flex flex-1 flex-wrap items-end gap-2 sm:justify-end">
                            <flux:select name="status" :label="__('Move selected to')" class="min-w-40">
                                @foreach ([FulfillmentStatus::Processing, FulfillmentStatus::Ready, FulfillmentStatus::Shipped, FulfillmentStatus::PickedUp, FulfillmentStatus::Completed] as $status)
                                    <flux:select.option :value="$status->value">{{ $status->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>

                            <flux:button type="submit" variant="primary" class="h-11!">{{ __('Apply') }}</flux:button>
                        </div>

                        <flux:text class="basis-full">{{ __('Orders move one step at a time, and only fully paid orders ship or get picked up. Moving down-payment orders to Ready asks their buyers for the rest.') }}</flux:text>
                    </div>

                    <ul class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($orders as $order)
                            <li class="flex gap-3 p-4">
                                <label class="-m-3 flex size-11 shrink-0 items-center justify-center">
                                    <input
                                        type="checkbox"
                                        name="orders[]"
                                        value="{{ $order->id }}"
                                        class="size-5 accent-zinc-800 dark:accent-white"
                                        x-model="selected"
                                    >
                                    <span class="sr-only">{{ __('Select order :code', ['code' => $order->code]) }}</span>
                                </label>

                                <div class="grid min-w-0 flex-1 gap-2 md:grid-cols-[minmax(0,1fr)_9rem_13rem] md:gap-4">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-baseline gap-x-2">
                                            <flux:link :href="route('orders.show', $order)" wire:navigate class="inline-flex min-h-11 items-center font-medium">{{ $order->code }}</flux:link>
                                            <flux:text variant="strong">{{ $order->customer_name }}</flux:text>
                                        </div>
                                        <flux:text class="line-clamp-2">{{ $order->items->filter(fn ($item) => $item->availableQty() > 0)->map(fn ($item) => $item->item_name.' ×'.$item->availableQty())->join(', ') }}</flux:text>
                                        <flux:text>{{ datetime_wib($order->created_at) }}</flux:text>
                                    </div>

                                    <div class="tabular-nums md:text-end">
                                        <flux:text variant="strong">{{ rupiah($order->total()) }}</flux:text>
                                        <flux:text>{{ __(':amount paid', ['amount' => rupiah($order->amount_paid)]) }}</flux:text>
                                        @if ($order->awaitsShippingFee() && $order->canChangeShippingFee())
                                            <flux:text>{{ __('Shipping fee not set') }}</flux:text>
                                        @endif
                                        @if ($order->refundOwed() > 0)
                                            <flux:text variant="strong">{{ __(':amount to send back', ['amount' => rupiah($order->refundOwed())]) }}</flux:text>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap content-start gap-1.5">
                                        <x-order-status :status="$order->payment_status" :label="$order->paymentLabel()" />
                                        <x-order-status :status="$order->fulfillment_status" />
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </form>

                <x-pager :paginator="$orders" />
            @endif
        @endif
    </div>
</x-layouts::app>
