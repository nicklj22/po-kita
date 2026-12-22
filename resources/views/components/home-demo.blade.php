@props(['products'])

{{-- A working example PO: what the visitor orders on the left shows up in the recap on the right. See resources/js/demo.js. --}}
<section x-data x-init="$store.demo.load(@js($products))" aria-labelledby="demo-heading">
    <div class="px-4 px-lg-5 py-5 row g-3 align-items-end">
        <div class="col-lg-7">
            <h2 id="demo-heading" class="h1">{{ __('Try a PO from both sides') }}</h2>
            <p class="mt-2">{{ __('Order as a buyer, then watch the seller\'s recap change. This is an example, so nothing is sent or saved.') }}</p>
        </div>
        <div class="col-lg-5 text-lg-end on-wall">
            <button type="button" class="btn btn-light" x-on:click="$store.demo.reset()"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> {{ __('Start over') }}</button>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div id="demo-buyer" class="card h-100" tabindex="-1">
                <div class="card-body p-4 p-lg-5 vstack gap-4">
                    <h3 class="h2">{{ __('What your buyer sees') }}</h3>

                    <ul class="list-group list-group-flush">
                        @foreach ($products as $i => $product)
                            <li class="list-group-item d-flex flex-wrap align-items-center gap-3">
                                <img src="{{ $product['image'] }}" alt="" width="60" height="60" class="thumb" loading="lazy">
                                <div class="col">
                                    <p class="fw-bold">{{ $product['name'] }}</p>
                                    <p class="font-monospace small text-body-secondary">
                                        <span class="d-block d-sm-inline me-sm-2 text-nowrap">{{ rupiah($product['price']) }}</span>
                                        <span class="text-nowrap" x-text="$store.demo.left({{ $i }}) > 0 ? @js(__(':count left')).replace(':count', $store.demo.left({{ $i }})) : @js(__('Sold out'))">{{ __(':count left', ['count' => $product['quota']]) }}</span>
                                    </p>
                                </div>
                                <div class="demo-stepper d-flex align-items-center justify-content-between" role="group" aria-label="{{ __('Quantity of :name', ['name' => $product['name']]) }}">
                                    <button type="button" class="btn btn-light btn-round" x-on:click="$store.demo.remove({{ $i }})" x-bind:disabled="! $store.demo.cart[{{ $i }}]" aria-label="{{ __('Remove one :name', ['name' => $product['name']]) }}"><i class="bi bi-dash-lg" aria-hidden="true"></i></button>
                                    <span class="fw-bold" aria-live="polite" x-text="$store.demo.cart[{{ $i }}]" x-effect="$store.demo.cart[{{ $i }}] && bump($el)">0</span>
                                    <button type="button" class="btn btn-dark btn-round" x-on:click="$store.demo.add({{ $i }})" x-bind:disabled="! $store.demo.canAdd({{ $i }})" aria-label="{{ __('Add one :name', ['name' => $product['name']]) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <hr class="ticket-tear mx-n4 mx-lg-n5">

                    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
                        <div>
                            <p x-text="Number($store.demo.percent) ? @js(__('Down payment, due now')) : @js(__('Total'))">{{ __('Down payment, due now') }}</p>
                            <p class="amount-lg" x-text="$store.demo.rupiah($store.demo.now)">Rp 0</p>
                            <p class="font-monospace small text-body-secondary" x-text="@js(__('Later: :amount')).replace(':amount', $store.demo.rupiah($store.demo.total - $store.demo.now))">{{ __('Later: :amount', ['amount' => 'Rp 0']) }}</p>
                        </div>
                        <button type="button" class="btn btn-primary btn-lg" x-on:click="$store.demo.place()" x-bind:disabled="! $store.demo.open || $store.demo.total === 0">{{ __('Place example order') }}</button>
                    </div>

                    <p class="demo-message" role="status" x-text="! $store.demo.open
                        ? @js(__('This PO is no longer taking orders.'))
                        : ($store.demo.total === 0 && $store.demo.orders.length
                            ? @js(__('Order :code is in. It is in the recap now.')).replace(':code', $store.demo.orders[0].code)
                            : ($store.demo.total === 0 ? @js(__('Tap + to add something.')) : ''))">{{ __('Tap + to add something.') }}</p>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div id="demo-seller" class="card h-100" tabindex="-1">
                <div class="card-body p-4 p-lg-5 vstack gap-4">
                    <h3 class="h2">{{ __('What you see') }}</h3>

                    <div class="form-check form-switch">
                        <input type="checkbox" class="form-check-input" role="switch" id="demo-open" checked x-bind:checked="$store.demo.open" x-on:change="$store.demo.toggleOpen($event.target.checked)">
                        <label class="form-check-label fw-bold" for="demo-open">{{ __('Take orders') }}</label>
                    </div>

                    <div>
                        <label class="form-label d-flex justify-content-between" for="demo-percent">
                            {{ __('Down payment') }}
                            <span class="font-monospace fw-normal" x-text="$store.demo.percent + '%'">50%</span>
                        </label>
                        <input type="range" class="form-range" id="demo-percent" min="0" max="90" step="10" value="50" x-model="$store.demo.percent">
                    </div>

                    <dl class="vstack gap-3">
                        @foreach ($products as $i => $product)
                            <div>
                                <div class="d-flex justify-content-between gap-3">
                                    <dt class="fw-normal">{{ $product['name'] }}</dt>
                                    <dd class="font-monospace text-nowrap" x-text="($store.demo.sold[{{ $i }}] ?? 0) + ' / {{ $product['quota'] }}'">0 / {{ $product['quota'] }}</dd>
                                </div>
                                <div class="progress mt-1" aria-hidden="true"><div class="progress-bar bg-success" x-bind:style="{ width: (100 * ($store.demo.sold[{{ $i }}] ?? 0) / {{ $product['quota'] }}) + '%' }"></div></div>
                            </div>
                        @endforeach
                    </dl>

                    <dl class="row row-cols-2 g-3 mt-auto border-top">
                        <div class="col">
                            <dt class="font-monospace small text-body-secondary">{{ __('Received') }}</dt>
                            <dd class="h2 text-nowrap" x-text="$store.demo.rupiah($store.demo.received)" x-effect="$store.demo.received && bump($el)">Rp 0</dd>
                        </div>
                        <div class="col">
                            <dt class="font-monospace small text-body-secondary">{{ __('Still to be paid') }}</dt>
                            <dd class="h2 text-nowrap" x-text="$store.demo.rupiah($store.demo.unpaid)">Rp 0</dd>
                        </div>
                    </dl>

                    <p x-show="! $store.demo.orders.length" class="text-body-secondary">{{ __('No orders yet. Place one as the buyer.') }}</p>
                    <ul class="list-unstyled vstack gap-1 font-monospace small" x-show="$store.demo.orders.length" x-cloak>
                        <template x-for="order in $store.demo.orders.slice(0, 3)" :key="order.code">
                            <li class="order-in">
                                <span x-text="order.code"></span>
                                <span class="float-end" x-text="$store.demo.rupiah(order.total)"></span>
                            </li>
                        </template>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>
