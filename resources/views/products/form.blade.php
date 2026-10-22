@php
    $variants = session()->hasOldInput()
        ? array_values(old('variants', []))
        : ($product?->variants->map->only(['id', 'name', 'extra_price'])->all() ?? []);
@endphp

<form
    method="POST"
    action="{{ $product ? route('products.update', $product) : route('batches.products.store', $batch) }}"
    enctype="multipart/form-data"
    class="space-y-6"
    x-data="{ variants: @js($variants) }"
>
    @csrf
    @if ($product)
        @method('PUT')
    @endif

    <flux:input name="name" :label="__('Product name')" :value="old('name', $product?->name)" required autofocus />

    <div class="grid items-start gap-6 sm:grid-cols-2">
        <flux:input.group name="price" :label="__('Price')">
            <flux:input.group.prefix>Rp</flux:input.group.prefix>
            <flux:input type="number" name="price" min="1" :value="old('price', $product?->price)" required />
        </flux:input.group>

        <flux:input
            type="number"
            name="quota"
            min="1"
            :label="__('Quota')"
            :description="__('Leave it empty for no limit.')"
            :value="old('quota', $product?->quota)"
        />
    </div>

    <div class="flex items-end gap-4">
        @if ($product?->imageUrl())
            <img src="{{ $product->imageUrl() }}" alt="{{ __('Current image') }}" class="size-16 shrink-0 rounded-md border border-zinc-200 object-cover dark:border-zinc-700">
        @endif

        <x-file-input name="image" accept="image/jpeg,image/png,image/webp" :label="__('Image')" :description="__('JPG, PNG, or WebP, up to 2 MB.')" />
    </div>

    <flux:fieldset>
        <flux:legend>{{ __('Variants') }}</flux:legend>
        <flux:description>{{ __('Optional, such as sizes or flavours. The extra price is added to the product price.') }}</flux:description>

        <div class="mt-3 space-y-2">
            <template x-for="(variant, index) in variants" :key="index">
                <div class="flex items-center gap-2">
                    <input type="hidden" x-bind:name="`variants[${index}][id]`" x-bind:value="variant.id ?? ''">

                    <flux:input x-model="variant.name" x-bind:name="`variants[${index}][name]`" :placeholder="__('Variant name')" :aria-label="__('Variant name')" required />

                    <flux:input.group class="max-w-48">
                        <flux:input.group.prefix>+Rp</flux:input.group.prefix>
                        <flux:input type="number" min="0" x-model="variant.extra_price" x-bind:name="`variants[${index}][extra_price]`" placeholder="0" :aria-label="__('Extra price')" />
                    </flux:input.group>

                    <flux:button variant="ghost" icon="x-mark" class="size-11!" x-on:click="variants.splice(index, 1)" :aria-label="__('Remove variant')" />
                </div>
            </template>
        </div>

        <flux:error name="variants" />

        <flux:button icon="plus" class="h-11! mt-3" x-on:click="variants.push({ id: null, name: '', extra_price: '' })">
            {{ __('Add variant') }}
        </flux:button>
    </flux:fieldset>

    <div class="flex gap-2">
        <flux:button variant="primary" type="submit" class="h-11!" data-test="save-product-button">{{ __('Save') }}</flux:button>
        <flux:button variant="ghost" class="h-11!" :href="route('batches.show', $batch)" wire:navigate>{{ __('Cancel') }}</flux:button>
    </div>
</form>
