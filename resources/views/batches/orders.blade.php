@use('App\Enums\FulfillmentStatus')
@use('App\Enums\PaymentStatus')

@php
    $activeFilters = array_filter($filters, fn ($value) => filled($value));
    $pageIds = $orders->getCollection()->map(fn ($order) => (string) $order->id)->values();
    $skipped = session('skipped', []);
@endphp

<x-layouts::app :title="__('Orders · :title', ['title' => $batch->title])">
    <div class="vstack gap-4">
        <div class="vstack gap-3">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $batch->title }}</h1>
                <x-batch-status :status="$batch->displayStatus()" />
            </div>

            <x-batch-nav :batch="$batch" />
        </div>

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" />
        @endif

        @if ($skipped !== [])
            <x-notice icon="exclamation-triangle" :heading="trans_choice('{1} 1 order was not moved|[2,*] :count orders were not moved', count($skipped))">
                <ul class="mt-2 ps-3">
                    @foreach ($skipped as $order)
                        <li><span class="fw-bold">{{ $order['code'] }}</span>: {{ $order['reason'] }}</li>
                    @endforeach
                </ul>
            </x-notice>
        @endif

        @if ($errors->any())
            <x-notice color="danger" icon="x-circle" :heading="$errors->first()" />
        @endif

        @if (! $hasOrders)
            <x-notice icon="bag" :heading="__('No orders yet')" :text="__('Orders show up here as soon as buyers check out through the batch link.')" />
        @else
            <form method="GET" action="{{ route('batches.orders.index', $batch) }}" role="search" class="row g-3 align-items-end">
                <x-input type="search" name="search" :label="__('Search')" :value="$filters['search'] ?? ''" :placeholder="__('Order code, name, or WhatsApp')" wrapper="col-12 col-lg" />

                <x-select name="payment" :label="__('Payment')" wrapper="col-sm-6 col-lg-3">
                    <option value="">{{ __('Any payment') }}</option>
                    {{-- No order can expire until unpaid orders get a payment deadline, so Expired would always match nothing. --}}
                    @foreach (PaymentStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(($filters['payment'] ?? null) === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </x-select>

                <x-select name="fulfillment" :label="__('Fulfilment')" wrapper="col-sm-6 col-lg-3">
                    <option value="">{{ __('Any fulfilment') }}</option>
                    @foreach (FulfillmentStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(($filters['fulfillment'] ?? null) === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </x-select>

                <div class="col-lg-auto d-flex gap-2">
                    <button type="submit" class="btn btn-light">{{ __('Filter') }}</button>
                    @if ($activeFilters !== [])
                        <a href="{{ route('batches.orders.index', $batch) }}" class="btn btn-link">{{ __('Clear') }}</a>
                    @endif
                </div>
            </form>

            @if ($orders->total() > 0)
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <p class="text-body-secondary">
                        {{ $activeFilters === []
                            ? trans_choice('{1} 1 order|[2,*] :count orders', $orders->total())
                            : trans_choice('{1} 1 order matches these filters|[2,*] :count orders match these filters', $orders->total()) }}
                    </p>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('batches.export', ['batch' => $batch, 'report' => 'orders', 'format' => 'xlsx'] + $activeFilters) }}" class="btn btn-light"><i class="bi bi-download me-1" aria-hidden="true"></i> {{ __('Excel') }}</a>
                        <a href="{{ route('batches.export', ['batch' => $batch, 'report' => 'orders', 'format' => 'pdf'] + $activeFilters) }}" class="btn btn-light"><i class="bi bi-download me-1" aria-hidden="true"></i> {{ __('PDF') }}</a>
                        <a href="{{ route('batches.export', ['batch' => $batch, 'report' => 'labels', 'format' => 'pdf'] + $activeFilters) }}" class="btn btn-light"><i class="bi bi-printer me-1" aria-hidden="true"></i> {{ __('Shipping labels') }}</a>
                    </div>
                </div>
            @endif

            @if ($orders->isEmpty())
                <x-notice icon="search" :heading="__('No orders match these filters')" :text="__('Try another search or set a filter back to Any.')" />
            @else
                <form
                    method="POST"
                    action="{{ route('batches.orders.status', $batch) }}"
                    class="vstack gap-3"
                    x-data="{ selected: [], ids: @js($pageIds) }"
                >
                    @csrf
                    @method('PATCH')

                    <div class="d-flex flex-wrap align-items-end gap-3 border rounded p-3">
                        <div class="form-check py-2 mb-0">
                            <input
                                type="checkbox"
                                id="select-all"
                                class="form-check-input"
                                x-bind:checked="selected.length === ids.length"
                                x-on:change="selected = $event.target.checked ? [...ids] : []"
                            >
                            <label for="select-all" class="form-check-label fw-bold ps-1">{{ __('Select all on this page') }}</label>
                        </div>

                        <p class="font-monospace py-2 me-auto" aria-live="polite" x-text="selected.length === 1 ? @js(__('1 selected')) : @js(__(':count selected')).replace(':count', selected.length)">{{ __(':count selected', ['count' => 0]) }}</p>

                        <x-select name="status" :label="__('Move selected to')">
                            @foreach ([FulfillmentStatus::Processing, FulfillmentStatus::Ready, FulfillmentStatus::Shipped, FulfillmentStatus::PickedUp, FulfillmentStatus::Completed] as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </x-select>

                        <button type="submit" class="btn btn-primary">{{ __('Apply') }}</button>

                        <p class="small text-body-secondary w-100">{{ __('Orders move one step at a time, and only fully paid orders ship or get picked up. Moving down-payment orders to Ready asks their buyers for the rest.') }}</p>
                    </div>

                    <ul class="list-group list-group-flush">
                        @foreach ($orders as $order)
                            <li class="list-group-item d-flex gap-2">
                                <label class="p-2 ps-0">
                                    <input type="checkbox" name="orders[]" value="{{ $order->id }}" class="form-check-input fs-6" x-model="selected">
                                    <span class="visually-hidden">{{ __('Select order :code', ['code' => $order->code]) }}</span>
                                </label>

                                <div class="row g-2 flex-grow-1">
                                    <div class="col-md">
                                        <p>
                                            <a href="{{ route('orders.show', $order) }}" class="link-tap font-monospace me-2">{{ $order->code }}</a>
                                            {{ $order->customer_name }}
                                        </p>
                                        <p class="text-body-secondary">{{ $order->items->filter(fn ($item) => $item->availableQty() > 0)->map(fn ($item) => $item->item_name.' ×'.$item->availableQty())->join(', ') }}</p>
                                        <p class="small text-body-secondary">{{ datetime_wib($order->created_at) }}</p>
                                    </div>

                                    <div class="col-md-3 text-md-end font-monospace">
                                        <p>{{ rupiah($order->total()) }}</p>
                                        <p class="small text-body-secondary">{{ __(':amount paid', ['amount' => rupiah($order->amount_paid)]) }}</p>
                                        @if ($order->awaitsShippingFee() && $order->canChangeShippingFee())
                                            <p class="small text-body-secondary">{{ __('Shipping fee not set') }}</p>
                                        @endif
                                        @if ($order->refundOwed() > 0)
                                            <p class="small fw-bold">{{ __(':amount to send back', ['amount' => rupiah($order->refundOwed())]) }}</p>
                                        @endif
                                    </div>

                                    <div class="col-md-3 d-flex flex-wrap align-content-start gap-1">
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
