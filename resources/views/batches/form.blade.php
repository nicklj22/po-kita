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
    class="space-y-6"
    x-data="{ dpType: @js($dpType), shipping: @js($allowShipping), pickup: @js($allowPickup) }"
>
    @csrf
    @if ($batch)
        @method('PUT')
    @endif

    <flux:input name="title" :label="__('Title')" :value="old('title', $batch?->title)" required autofocus />

    <flux:input
        name="slug"
        :label="__('Batch link')"
        :description="$batch
            ? __('Buyers order at :url. Links you already shared keep working if you change it.', ['url' => route('batches.public', $batch)])
            : __('The end of your order link, :base/your-batch. Leave it empty to use the title.', ['base' => url('po')])"
        :value="old('slug', $batch?->slug)"
    />

    <div class="grid gap-6 sm:grid-cols-2">
        <flux:input type="datetime-local" name="opens_at" :label="__('Opens at (WIB)')" :value="$opensAt" required />
        <flux:input type="datetime-local" name="closes_at" :label="__('Closes at (WIB)')" :value="$closesAt" required />
    </div>

    <flux:select name="dp_type" :label="__('Down payment')" x-model="dpType">
        @foreach (\App\Enums\DpType::cases() as $option)
            <flux:select.option :value="$option->value" :selected="$option->value === $dpType">{{ $option->label() }}</flux:select.option>
        @endforeach
    </flux:select>

    <div x-show="dpType !== 'none'">
        <flux:input.group
            name="dp_value"
            :label="__('Down payment amount')"
            :description="__('Buyers pay this when they order, and the rest when the goods are ready.')"
        >
            <flux:input type="number" name="dp_value" min="1" :value="old('dp_value', $batch?->dp_value ?: null)" />
            <flux:input.group.suffix>
                <span x-text="dpType === 'percent' ? '%' : 'rupiah'"></span>
            </flux:input.group.suffix>
        </flux:input.group>
    </div>

    <flux:input.group
        name="payment_window_hours"
        :label="__('Time to pay (optional)')"
        :description="__('An order that is not paid within this time expires, and its items go back on sale. Leave it empty for no limit. A change only counts for new orders.')"
    >
        <flux:input type="number" name="payment_window_hours" min="1" max="168" :value="old('payment_window_hours', $batch ? $batch->payment_window_hours : 24)" />
        <flux:input.group.suffix>{{ __('hours') }}</flux:input.group.suffix>
    </flux:input.group>

    <fieldset class="space-y-3">
        <legend class="text-sm font-medium text-zinc-800 dark:text-white">{{ __('Delivery') }}</legend>

        <div class="card divide-y divide-zinc-200 dark:divide-zinc-700">
            <div class="space-y-4 p-4">
                <label class="-m-4 flex min-h-11 items-center gap-3 p-4">
                    <input type="hidden" name="allow_shipping" value="0">
                    <input type="checkbox" name="allow_shipping" value="1" class="size-5 accent-zinc-800 dark:accent-white" x-model="shipping" @checked($allowShipping)>
                    <span class="text-sm font-medium text-zinc-800 dark:text-white">{{ __('Ship to the buyer') }}</span>
                </label>
                <div x-show="shipping" @if (! $allowShipping) x-cloak @endif>
                    <flux:input.group
                        name="flat_shipping_fee"
                        :label="__('Shipping fee per order (optional)')"
                        :description="__('Every order pays this. Leave it empty to set the fee for each order yourself, before you mark it ready.')"
                    >
                        <flux:input.group.prefix>Rp</flux:input.group.prefix>
                        <flux:input type="number" name="flat_shipping_fee" min="0" :value="old('flat_shipping_fee', $batch?->flat_shipping_fee)" />
                    </flux:input.group>
                </div>
            </div>

            <div class="space-y-4 p-4">
                <label class="-m-4 flex min-h-11 items-center gap-3 p-4">
                    <input type="hidden" name="allow_pickup" value="0">
                    <input type="checkbox" name="allow_pickup" value="1" class="size-5 accent-zinc-800 dark:accent-white" x-model="pickup" @checked($allowPickup)>
                    <span class="text-sm font-medium text-zinc-800 dark:text-white">{{ __('Let the buyer pick it up') }}</span>
                </label>
                <div x-show="pickup" @if (! $allowPickup) x-cloak @endif>
                    <flux:input
                        name="pickup_location"
                        :label="__('Pickup place and time')"
                        :description="__('Buyers see this on the batch page, so leave out anything you do not want to share with everyone.')"
                        :value="old('pickup_location', $batch?->pickup_location)"
                        maxlength="200"
                    />
                </div>
            </div>
        </div>

        <flux:error name="allow_shipping" />
    </fieldset>

    <div class="flex gap-2">
        <flux:button variant="primary" type="submit" class="h-11!" data-test="save-batch-button">{{ __('Save') }}</flux:button>
        <flux:button variant="ghost" class="h-11!" :href="$batch ? route('batches.show', $batch) : route('batches.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
    </div>
</form>
