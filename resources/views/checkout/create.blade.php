@php
    $subtotal = $lines->sum(fn ($line) => $line['unit_price'] * $line['qty']);
    $downPayment = $batch->dpAmountFor($subtotal);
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

    <div class="row g-3">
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
                        @if ($downPayment > 0)
                            <li class="d-flex justify-content-between gap-3 fw-bold">
                                <span>{{ __('Total') }}</span>
                                <span class="text-nowrap">{{ rupiah($subtotal) }}</span>
                            </li>
                        @endif
                    </ul>
                </div>

                <hr class="ticket-tear">

                <div class="card-body">
                    <p>{{ $downPayment > 0 ? __('Down payment, paid now') : __('Total') }}</p>
                    <p class="amount-lg">{{ rupiah($downPayment > 0 ? $downPayment : $subtotal) }}</p>

                    @if ($downPayment > 0)
                        <p class="d-flex justify-content-between gap-3 text-body-secondary mt-2">
                            <span>{{ __('Rest, paid when your order is ready') }}</span>
                            <span class="font-monospace text-nowrap">{{ rupiah($subtotal - $downPayment) }}</span>
                        </p>
                    @endif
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
                <input type="hidden" name="shown_total" value="{{ $subtotal }}">

                <div class="card-body vstack gap-4">
                    <h2>{{ __('Your details') }}</h2>

                    <x-input name="customer_name" :label="__('Name')" :value="old('customer_name')" autocomplete="name" required />

                    <x-input
                        type="tel"
                        name="customer_whatsapp"
                        :label="__('WhatsApp number')"
                        :hint="__('The seller contacts you here about your order.')"
                        :value="old('customer_whatsapp')"
                        placeholder="08xxxxxxxxxx"
                        autocomplete="tel"
                        required
                   
                    />

                    <x-textarea
                        name="shipping_address"
                        :label="__('Shipping address')"
                        :hint="__('Street and house number, district, city, and postal code.')"
                        rows="3"
                        autocomplete="street-address"
                        required
                    >{{ old('shipping_address') }}</x-textarea>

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
                        <p class="text-center text-body-secondary">{{ __('You get an order code and a link to track your order.') }}</p>
                    </div>
                </div>
            </form>
        </div>
    </div>
</x-layouts::public>
