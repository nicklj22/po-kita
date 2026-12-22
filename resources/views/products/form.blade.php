@php
    $variants = session()->hasOldInput()
        ? array_values(old('variants', []))
        : ($product?->variants->map->only(['id', 'name', 'extra_price'])->all() ?? []);
@endphp

<form
    method="POST"
    action="{{ $product ? route('products.update', $product) : route('batches.products.store', $batch) }}"
    enctype="multipart/form-data"
    class="vstack gap-4"
    x-data="{ variants: @js($variants) }"
>
    @csrf
    @if ($product)
        @method('PUT')
    @endif

    <x-input name="name" :label="__('Product name')" :value="old('name', $product?->name)" required autofocus />

    <div class="row row-cols-1 row-cols-sm-2 g-4 align-items-end">
        <x-input type="number" name="price" min="1" :label="__('Price')" before="Rp" :value="old('price', $product?->price)" required />
        <x-input type="number" name="quota" min="1" :label="__('Quota')" :hint="__('Leave it empty for no limit.')" :value="old('quota', $product?->quota)" />
    </div>

    <div class="d-flex align-items-end gap-3">
        @if ($product?->imageUrl())
            <img src="{{ $product->imageUrl() }}" alt="{{ __('Current image') }}" class="thumb">
        @endif

        <x-file-input name="image" accept="image/jpeg,image/png,image/webp" :label="__('Image')" :hint="__('JPG, PNG, or WebP, up to 2 MB.')" />
    </div>

    <fieldset class="vstack gap-3">
        <div>
            <legend class="form-label fs-6">{{ __('Variants') }}</legend>
            <p class="form-text">{{ __('Optional, such as sizes or flavours. The extra price is added to the product price.') }}</p>
        </div>

        <template x-for="(variant, index) in variants" :key="index">
            <div class="row g-2">
                <input type="hidden" x-bind:name="`variants[${index}][id]`" x-bind:value="variant.id ?? ''">
                <div class="col-12 col-sm">
                    <input type="text" class="form-control" x-model="variant.name" x-bind:name="`variants[${index}][name]`" placeholder="{{ __('Variant name') }}" aria-label="{{ __('Variant name') }}" required>
                </div>
                <div class="col-12 col-sm-6">
                    <div class="input-group">
                        <span class="input-group-text">+Rp</span>
                        <input type="number" min="0" class="form-control" x-model="variant.extra_price" x-bind:name="`variants[${index}][extra_price]`" placeholder="0" aria-label="{{ __('Extra price') }}">
                        <button type="button" class="btn btn-light px-3" x-on:click="variants.splice(index, 1)" aria-label="{{ __('Remove variant') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                    </div>
                </div>
            </div>
        </template>

        @if ($message = $errors->first('variants') ?: $errors->first('variants.*'))
            <div class="invalid-feedback d-block">{{ $message }}</div>
        @endif

        <button type="button" class="btn btn-light" x-on:click="variants.push({ id: null, name: '', extra_price: '' })"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> {{ __('Add variant') }}</button>
    </fieldset>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary" data-test="save-product-button">{{ __('Save') }}</button>
        <a href="{{ route('batches.show', $batch) }}" class="btn btn-link">{{ __('Cancel') }}</a>
    </div>
</form>
