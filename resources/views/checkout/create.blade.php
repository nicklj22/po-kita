@use('App\Enums\DeliveryMethod')
@use('App\Notifications\Channels\WhatsAppChannel')

@php
    $subtotal = $lines->sum(fn ($line) => $line['unit_price'] * $line['qty']);
    $downPayment = $batch->dpAmountFor($subtotal);
    $methods = $batch->deliveryMethods();
    $delivery = collect($methods)->first(fn ($method) => $method->value === old('delivery_method')) ?? $methods[0];
    $totals = collect($methods)->mapWithKeys(fn ($method) => [$method->value => $subtotal + ($batch->shippingFeeFor($method) ?? 0)]);
@endphp

<x-layouts::public :title="__('Checkout')" :description="$batch->title" :indexable="false">
    <x-slot:hero>
        <div class="vstack gap-3 px-2 px-lg-4 py-4">
            <x-store-header :store="$batch->store" />
            <div>
                <h1 class="display-5 fw-bold">{{ __('Checkout') }}</h1>
                <p class="text-body-secondary">{{ $batch->title }}</p>
            </div>
        </div>
    </x-slot:hero>

    <div class="row g-3" x-data="{ delivery: @js($delivery->value), totals: @js($totals) }">
        @error('order')
            <div class="col-12">
                <x-notice color="danger" icon="x-circle" :heading="$message" />
            </div>
        @enderror

        <div class="col-lg-5">
            <section class="card" aria-labelledby="order-heading">
                <div class="card-body vstack gap-3">
                    <div class="d-flex align-items-center justify-content-between gap-3">
                        <h2 id="order-heading">{{ __('Your order') }}</h2>
                        <a href="{{ route('batches.public', $batch) }}" class="link-tap">{{ __('Change items') }}</a>
                    </div>

                    <ul class="list-unstyled vstack gap-2">
                        @foreach ($lines as $line)
                            <li class="d-flex justify-content-between gap-3">
                                <span>
                                    {{ $line['name'] }}
                                    <span class="d-block small font-monospace text-body-secondary">{{ $line['qty'] }} × {{ rupiah($line['unit_price']) }}</span>
                                </span>
                                <span class="font-monospace text-nowrap">{{ rupiah($line['unit_price'] * $line['qty']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <hr class="ticket-tear">

                <div class="card-body">
                    @foreach ($methods as $method)
                        @php($fee = $batch->shippingFeeFor($method))
                        @php($totalLabel = $fee === null ? __('Total without shipping') : __('Total'))
                        <div x-show="delivery === @js($method->value)" @if ($method !== $delivery) x-cloak @endif>
                            @if ($method === DeliveryMethod::Shipping)
                                <p class="d-flex justify-content-between gap-3 mb-2">
                                    <span>{{ __('Shipping fee') }}</span>
                                    <span class="font-monospace text-end">{{ $fee === null ? __('Added by the seller later') : ($fee === 0 ? __('Free') : rupiah($fee)) }}</span>
                                </p>
                            @endif

                            @if ($downPayment > 0)
                                <p class="d-flex justify-content-between gap-3 fw-bold mb-3">
                                    <span>{{ $totalLabel }}</span>
                                    <span class="text-nowrap">{{ rupiah($totals[$method->value]) }}</span>
                                </p>
                            @endif

                            <p>{{ $downPayment > 0 ? __('Down payment, paid now') : $totalLabel }}</p>
                            <p class="amount-lg">{{ rupiah($downPayment > 0 ? $downPayment : $totals[$method->value]) }}</p>

                            @if ($downPayment > 0)
                                <p class="d-flex justify-content-between gap-3 text-body-secondary mt-2">
                                    <span>{{ $fee === null ? __('Rest, paid with the shipping fee when your order is ready') : __('Rest, paid when your order is ready') }}</span>
                                    <span class="font-monospace text-nowrap">{{ rupiah($totals[$method->value] - $downPayment) }}</span>
                                </p>
                            @elseif ($fee === null)
                                <p class="text-body-secondary mt-2">{{ __('You pay the shipping fee when your order is ready.') }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <div class="col-lg-7">
            <form method="POST" action="{{ route('checkout.store', $batch) }}" class="card">
                @csrf

                @foreach ($lines as $index => $line)
                    <input type="hidden" name="items[{{ $index }}][product_id]" value="{{ $line['product']->id }}">
                    <input type="hidden" name="items[{{ $index }}][variant_id]" value="{{ $line['variant']?->id }}">
                    <input type="hidden" name="items[{{ $index }}][qty]" value="{{ $line['qty'] }}">
                @endforeach
                <input type="hidden" name="shown_total" value="{{ $totals[$delivery->value] }}" x-bind:value="totals[delivery]">
                <input type="hidden" name="shown_down_payment" value="{{ $downPayment }}">

                <div class="card-body vstack gap-4">
                    <h2>{{ __('Your details') }}</h2>

                    <x-input name="customer_name" :label="__('Name')" :value="old('customer_name')" autocomplete="name" required />

                    <x-input
                        type="tel"
                        name="customer_whatsapp"
                        :label="__('WhatsApp number')"
                        :hint="__('The seller contacts you here about your order.').(WhatsAppChannel::isOn() ? ' '.__('You also get order updates on WhatsApp.') : '')"
                        :value="old('customer_whatsapp')"
                        placeholder="08xxxxxxxxxx"
                        autocomplete="tel"
                        required
                    />

                    @if (count($methods) > 1)
                        <fieldset>
                            <legend class="form-label fs-6">{{ __('How do you get your order?') }}</legend>
                            @foreach ($methods as $method)
                                <div class="form-check py-2 mb-0">
                                    <input type="radio" id="delivery-{{ $method->value }}" name="delivery_method" value="{{ $method->value }}" class="form-check-input" x-model="delivery" @checked($method === $delivery)>
                                    <label for="delivery-{{ $method->value }}" class="form-check-label ps-1">{{ $method === DeliveryMethod::Shipping ? __('Ship it to me') : __('I pick it up') }}</label>
                                </div>
                            @endforeach
                            @error('delivery_method')
                                <p class="invalid-feedback d-block">{{ $message }}</p>
                            @enderror
                        </fieldset>
                    @else
                        <input type="hidden" name="delivery_method" value="{{ $delivery->value }}">
                    @endif

                    @if ($batch->allow_shipping)
                        <div x-show="delivery === @js(DeliveryMethod::Shipping->value)" @if ($delivery !== DeliveryMethod::Shipping) x-cloak @endif>
                            <x-textarea
                                name="shipping_address"
                                :label="__('Shipping address')"
                                :hint="__('Street and house number, district, city, and postal code.')"
                                rows="3"
                                autocomplete="street-address"
                                x-bind:required="delivery === '{{ DeliveryMethod::Shipping->value }}'"
                            >{{ old('shipping_address') }}</x-textarea>
                        </div>
                    @endif

                    @if ($batch->allow_pickup)
                        <div x-show="delivery === @js(DeliveryMethod::Pickup->value)" @if ($delivery !== DeliveryMethod::Pickup) x-cloak @endif>
                            <h3>{{ __('Pickup place and time') }}</h3>
                            <p>{{ $batch->pickup_location }}</p>
                        </div>
                    @endif

                    <x-input
                        type="email"
                        name="customer_email"
                        :label="__('Email (optional)')"
                        :hint="__('For updates about your order.')"
                        :value="old('customer_email')"
                        autocomplete="email"
                    />

                    @if ($message = $errors->first('items') ?: $errors->first('items.*'))
                        <x-notice color="danger" icon="x-circle" :heading="$message" />
                    @endif

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary btn-lg">{{ __('Place order') }}</button>
                        <p class="text-center text-body-secondary">
                            {{ __('You get an order code and a link to track your order.') }}
                            @if ($batch->payment_window_hours !== null)
                                {{ trans_choice('{1} Pay within 1 hour, or the order expires.|[2,*] Pay within :count hours, or the order expires.', $batch->payment_window_hours) }}
                            @endif
                        </p>
                    </div>
                </div>
            </form>
        </div>
    </div>
</x-layouts::public>
