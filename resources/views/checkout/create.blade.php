@use('App\Enums\DeliveryMethod')

@php
    $subtotal = $lines->sum(fn ($line) => $line['unit_price'] * $line['qty']);
    $downPayment = $batch->dpAmountFor($subtotal);
    $methods = $batch->deliveryMethods();
    $delivery = collect($methods)->first(fn ($method) => $method->value === old('delivery_method')) ?? $methods[0];
    $totals = collect($methods)->mapWithKeys(fn ($method) => [$method->value => $subtotal + ($batch->shippingFeeFor($method) ?? 0)]);
@endphp

<x-layouts::public :title="__('Checkout')" :description="$batch->title" :indexable="false">
    <div class="space-y-6" x-data="{ delivery: @js($delivery->value), totals: @js($totals) }">
        <x-store-header :store="$batch->store" />

        <div class="space-y-1">
            <flux:heading size="xl" level="1">{{ __('Checkout') }}</flux:heading>
            <flux:text>{{ $batch->title }}</flux:text>
        </div>

        @error('order')
            <flux:callout variant="danger" icon="x-circle" :heading="$message" />
        @enderror

        <section class="nota-shadow" aria-labelledby="order-heading">
            <div class="nota">
            <div class="flex items-center justify-between gap-4 px-4 pt-2">
                <flux:heading size="lg" level="2" id="order-heading">{{ __('Your order') }}</flux:heading>
                <flux:link :href="route('batches.public', $batch)" class="inline-flex min-h-11 items-center text-sm">{{ __('Change items') }}</flux:link>
            </div>

            <ul class="px-4">
                @foreach ($lines as $line)
                    <li class="flex items-start justify-between gap-4 py-3">
                        <div class="min-w-0">
                            <flux:text variant="strong">{{ $line['name'] }}</flux:text>
                            <flux:text class="tabular-nums">{{ $line['qty'] }} × {{ rupiah($line['unit_price']) }}</flux:text>
                        </div>
                        <flux:text variant="strong" class="shrink-0 tabular-nums">{{ rupiah($line['unit_price'] * $line['qty']) }}</flux:text>
                    </li>
                @endforeach
            </ul>

            @foreach ($methods as $method)
                @php($fee = $batch->shippingFeeFor($method))
                <dl class="nota-line space-y-2 border-t p-4" x-show="delivery === @js($method->value)" @if ($method !== $delivery) x-cloak @endif>
                    @if ($method === DeliveryMethod::Shipping)
                        <div class="flex justify-between gap-4">
                            <dt><flux:text>{{ __('Shipping fee') }}</flux:text></dt>
                            <dd><flux:text class="text-end tabular-nums">{{ $fee === null ? __('Added by the seller later') : ($fee === 0 ? __('Free') : rupiah($fee)) }}</flux:text></dd>
                        </div>
                    @endif
                    <div class="flex justify-between gap-4">
                        <dt><flux:text variant="strong" class="font-medium">{{ $fee === null ? __('Total without shipping') : __('Total') }}</flux:text></dt>
                        <dd><flux:text variant="strong" class="font-medium whitespace-nowrap tabular-nums">{{ rupiah($totals[$method->value]) }}</flux:text></dd>
                    </div>

                    @if ($downPayment > 0)
                        <div class="flex justify-between gap-4">
                            <dt><flux:text>{{ __('Down payment, paid now') }}</flux:text></dt>
                            <dd><flux:text class="whitespace-nowrap tabular-nums">{{ rupiah($downPayment) }}</flux:text></dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt><flux:text>{{ $fee === null ? __('Rest, paid with the shipping fee when your order is ready') : __('Rest, paid when your order is ready') }}</flux:text></dt>
                            <dd><flux:text class="whitespace-nowrap tabular-nums">{{ rupiah($totals[$method->value] - $downPayment) }}</flux:text></dd>
                        </div>
                    @elseif ($fee === null)
                        <flux:text>{{ __('You pay the shipping fee when your order is ready.') }}</flux:text>
                    @endif
                </dl>
            @endforeach
            </div>
        </section>

        <form method="POST" action="{{ route('checkout.store', $batch) }}" class="space-y-6">
            @csrf

            @foreach ($lines as $index => $line)
                <input type="hidden" name="items[{{ $index }}][product_id]" value="{{ $line['product']->id }}">
                <input type="hidden" name="items[{{ $index }}][variant_id]" value="{{ $line['variant']?->id }}">
                <input type="hidden" name="items[{{ $index }}][qty]" value="{{ $line['qty'] }}">
            @endforeach
            <input type="hidden" name="shown_total" value="{{ $totals[$delivery->value] }}" x-bind:value="totals[delivery]">
            <input type="hidden" name="shown_down_payment" value="{{ $downPayment }}">

            <flux:heading size="lg" level="2">{{ __('Your details') }}</flux:heading>

            <flux:input name="customer_name" :label="__('Name')" :value="old('customer_name')" autocomplete="name" required />

            <flux:input
                type="tel"
                name="customer_whatsapp"
                :label="__('WhatsApp number')"
                :description="__('The seller contacts you here about your order.')"
                :value="old('customer_whatsapp')"
                placeholder="08xxxxxxxxxx"
                autocomplete="tel"
                required
            />

            @if (count($methods) > 1)
                <fieldset class="space-y-3">
                    <legend class="text-sm font-medium text-zinc-800 dark:text-white">{{ __('How do you get your order?') }}</legend>
                    <div class="card divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($methods as $method)
                            <label class="flex min-h-11 items-center gap-3 p-4">
                                <input type="radio" name="delivery_method" value="{{ $method->value }}" class="size-5 shrink-0 accent-zinc-800 dark:accent-white" x-model="delivery" @checked($method === $delivery)>
                                <span class="text-sm font-medium text-zinc-800 dark:text-white">{{ $method === DeliveryMethod::Shipping ? __('Ship it to me') : __('I pick it up') }}</span>
                            </label>
                        @endforeach
                    </div>
                    <flux:error name="delivery_method" />
                </fieldset>
            @else
                <input type="hidden" name="delivery_method" value="{{ $delivery->value }}">
            @endif

            @if ($batch->allow_shipping)
                <div x-show="delivery === @js(DeliveryMethod::Shipping->value)" @if ($delivery !== DeliveryMethod::Shipping) x-cloak @endif>
                    <flux:textarea
                        name="shipping_address"
                        :label="__('Shipping address')"
                        :description="__('Street and house number, district, city, and postal code.')"
                        rows="3"
                        autocomplete="street-address"
                        x-bind:required="delivery === '{{ DeliveryMethod::Shipping->value }}'"
                    >{{ old('shipping_address') }}</flux:textarea>
                </div>
            @endif

            @if ($batch->allow_pickup)
                <div x-show="delivery === @js(DeliveryMethod::Pickup->value)" @if ($delivery !== DeliveryMethod::Pickup) x-cloak @endif>
                    <flux:heading>{{ __('Pickup place and time') }}</flux:heading>
                    <flux:text>{{ $batch->pickup_location }}</flux:text>
                </div>
            @endif

            <flux:input
                type="email"
                name="customer_email"
                :label="__('Email (optional)')"
                :description="__('For updates about your order.')"
                :value="old('customer_email')"
                autocomplete="email"
            />

            <flux:error name="items" />

            <div class="space-y-2">
                <flux:button type="submit" variant="primary" class="h-12! w-full text-base!">{{ __('Place order') }}</flux:button>
                <flux:text class="text-center">
                    {{ __('You get an order code and a link to track your order.') }}
                    @if ($batch->payment_window_hours !== null)
                        {{ trans_choice('{1} Pay within 1 hour, or the order expires.|[2,*] Pay within :count hours, or the order expires.', $batch->payment_window_hours) }}
                    @endif
                </flux:text>
            </div>
        </form>
    </div>
</x-layouts::public>
