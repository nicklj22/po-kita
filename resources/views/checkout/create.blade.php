@php
    $subtotal = $lines->sum(fn ($line) => $line['unit_price'] * $line['qty']);
    $downPayment = $batch->dpAmountFor($subtotal);
@endphp

<x-layouts::public :title="__('Checkout')" :description="$batch->title" :indexable="false">
    <div class="space-y-6">
        <x-store-header :store="$batch->store" />

        <div class="space-y-1">
            <flux:heading size="xl" level="1">{{ __('Checkout') }}</flux:heading>
            <flux:text>{{ $batch->title }}</flux:text>
        </div>

        @error('order')
            <flux:callout variant="danger" icon="x-circle" :heading="$message" />
        @enderror

        <section class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800" aria-labelledby="order-heading">
            <div class="flex items-center justify-between gap-4 px-4 pt-2">
                <flux:heading size="lg" level="2" id="order-heading">{{ __('Your order') }}</flux:heading>
                <flux:link :href="route('batches.public', $batch)" class="inline-flex min-h-11 items-center text-sm">{{ __('Change items') }}</flux:link>
            </div>

            <ul class="divide-y divide-zinc-200 px-4 dark:divide-zinc-700">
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

            <dl class="space-y-2 border-t border-zinc-200 p-4 dark:border-zinc-700">
                <div class="flex justify-between gap-4">
                    <dt><flux:text variant="strong" class="font-medium">{{ __('Total') }}</flux:text></dt>
                    <dd><flux:text variant="strong" class="font-medium tabular-nums">{{ rupiah($subtotal) }}</flux:text></dd>
                </div>

                @if ($downPayment > 0)
                    <div class="flex justify-between gap-4">
                        <dt><flux:text>{{ __('Down payment, paid now') }}</flux:text></dt>
                        <dd><flux:text class="tabular-nums">{{ rupiah($downPayment) }}</flux:text></dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt><flux:text>{{ __('Rest, paid when your order is ready') }}</flux:text></dt>
                        <dd><flux:text class="tabular-nums">{{ rupiah($subtotal - $downPayment) }}</flux:text></dd>
                    </div>
                @endif
            </dl>
        </section>

        <form method="POST" action="{{ route('checkout.store', $batch) }}" class="space-y-6">
            @csrf

            @foreach ($lines as $index => $line)
                <input type="hidden" name="items[{{ $index }}][product_id]" value="{{ $line['product']->id }}">
                <input type="hidden" name="items[{{ $index }}][variant_id]" value="{{ $line['variant']?->id }}">
                <input type="hidden" name="items[{{ $index }}][qty]" value="{{ $line['qty'] }}">
            @endforeach
            <input type="hidden" name="shown_total" value="{{ $subtotal }}">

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

            <flux:textarea
                name="shipping_address"
                :label="__('Shipping address')"
                :description="__('Street and house number, district, city, and postal code.')"
                rows="3"
                autocomplete="street-address"
                required
            >{{ old('shipping_address') }}</flux:textarea>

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
                <flux:button type="submit" variant="primary" class="h-11! w-full">{{ __('Place order') }}</flux:button>
                <flux:text class="text-center">{{ __('You get an order code and a link to track your order.') }}</flux:text>
            </div>
        </form>
    </div>
</x-layouts::public>
