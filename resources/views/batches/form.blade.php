@php
    $dpType = old('dp_type', $batch?->dp_type->value ?? \App\Enums\DpType::None->value);
    $opensAt = old('opens_at', ($batch?->opens_at ?? now())->format('Y-m-d\TH:i'));
    $closesAt = old('closes_at', $batch?->closes_at->format('Y-m-d\TH:i'));
    $allowShipping = (bool) old('allow_shipping', $batch->allow_shipping ?? true);
    $allowPickup = (bool) old('allow_pickup', $batch->allow_pickup ?? false);
@endphp

<form
    method="POST"
    action="{{ $batch ? route('batches.update', $batch) : route('batches.store') }}"
    class="vstack gap-4"
    x-data="{
        dpType: @js($dpType),
        shipping: @js($allowShipping),
        pickup: @js($allowPickup),
        dpValue: @js(old('dp_value', $batch?->dp_value ?: null)),
        get dpExample() {
            const value = Number(this.dpValue);
            const max = this.dpType === 'percent' ? 100 : 100000000;

            if (this.dpType === 'none' || ! Number.isInteger(value) || value < 1 || value > max) {
                return '';
            }

            // Same rounding and cap as Batch::dpAmountFor().
            const order = 200000;
            const now = Math.min(this.dpType === 'percent' ? Math.ceil(order * value / 100) : value, order);
            const rupiah = (amount) => 'Rp ' + amount.toLocaleString('id-ID');

            return @js(__('On an order of :order, buyers pay :now now and :later later.'))
                .replace(':order', rupiah(order))
                .replace(':now', rupiah(now))
                .replace(':later', rupiah(order - now));
        },
    }"
>
    @csrf
    @if ($batch)
        @method('PUT')
    @endif

    <x-input name="title" :label="__('Title')" :value="old('title', $batch?->title)" required autofocus />

    <x-input
        name="slug"
        :label="__('Batch link')"
        :hint="$batch
            ? __('Buyers order at :url. Links you already shared keep working if you change it.', ['url' => route('batches.public', $batch)])
            : __('The end of your order link, :base/your-batch. Leave it empty to use the title.', ['base' => url('po')])"
        :value="old('slug', $batch?->slug)"
    />

    <div class="row row-cols-1 row-cols-sm-2 g-4">
        <x-input type="datetime-local" name="opens_at" :label="__('Opens at (WIB)')" :value="$opensAt" required />
        <x-input type="datetime-local" name="closes_at" :label="__('Closes at (WIB)')" :value="$closesAt" required />
    </div>

    <x-select name="dp_type" :label="__('Down payment')" x-model="dpType">
        @foreach (\App\Enums\DpType::cases() as $option)
            <option value="{{ $option->value }}" @selected($option->value === $dpType)>{{ $option->label() }}</option>
        @endforeach
    </x-select>

    <div x-show="dpType !== 'none'">
        <x-input
            type="number"
            name="dp_value"
            min="1"
            :value="old('dp_value', $batch?->dp_value ?: null)"
            x-on:input="dpValue = $el.value"
            :label="__('Down payment amount')"
            :hint="__('Buyers pay this when they order, and the rest when the goods are ready.')"
        >
            <x-slot:after><span x-text="dpType === 'percent' ? '%' : 'rupiah'"></span></x-slot:after>
        </x-input>
        <div aria-live="polite">
            <p class="form-text mt-2" x-show="dpExample" x-text="dpExample" x-cloak></p>
        </div>
    </div>

    <x-input
        type="number"
        name="payment_window_hours"
        min="1"
        max="168"
        :value="old('payment_window_hours', $batch ? $batch->payment_window_hours : 24)"
        :label="__('Time to pay (optional)')"
        :hint="__('An order that is not paid within this time expires, and its items go back on sale. Leave it empty for no limit. A change only counts for new orders.')"
        :after="__('hours')"
    />

    <fieldset class="vstack gap-2">
        <legend class="form-label fs-6">{{ __('Delivery') }}</legend>

        <div>
            <input type="hidden" name="allow_shipping" value="0">
            <div class="form-check py-2 mb-0">
                <input type="checkbox" id="allow_shipping" name="allow_shipping" value="1" class="form-check-input" x-model="shipping" @checked($allowShipping)>
                <label for="allow_shipping" class="form-check-label fw-bold ps-1">{{ __('Ship to the buyer') }}</label>
            </div>
            <div x-show="shipping" @if (! $allowShipping) x-cloak @endif>
                <x-input
                    type="number"
                    name="flat_shipping_fee"
                    min="0"
                    before="Rp"
                    :value="old('flat_shipping_fee', $batch?->flat_shipping_fee)"
                    :label="__('Shipping fee per order (optional)')"
                    :hint="__('Every order pays this. Leave it empty to set the fee for each order yourself, before you mark it ready.')"
                    wrapper="pb-3"
                />
            </div>
        </div>

        <div>
            <input type="hidden" name="allow_pickup" value="0">
            <div class="form-check py-2 mb-0">
                <input type="checkbox" id="allow_pickup" name="allow_pickup" value="1" class="form-check-input" x-model="pickup" @checked($allowPickup)>
                <label for="allow_pickup" class="form-check-label fw-bold ps-1">{{ __('Let the buyer pick it up') }}</label>
            </div>
            <div x-show="pickup" @if (! $allowPickup) x-cloak @endif>
                <x-input
                    name="pickup_location"
                    maxlength="200"
                    :value="old('pickup_location', $batch?->pickup_location)"
                    :label="__('Pickup place and time')"
                    :hint="__('Buyers see this on the batch page, so leave out anything you do not want to share with everyone.')"
                />
            </div>
        </div>

        @error('allow_shipping')
            <p class="invalid-feedback d-block">{{ $message }}</p>
        @enderror
    </fieldset>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary" data-test="save-batch-button">{{ __('Save') }}</button>
        <a href="{{ $batch ? route('batches.show', $batch) : route('batches.index') }}" class="btn btn-link">{{ __('Cancel') }}</a>
    </div>
</form>
