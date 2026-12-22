<x-layouts::app :title="__('Store profile')">
    <div class="col-lg-8 col-xl-6">
        <h1>{{ $store ? __('Store profile') : __('Set up your store') }}</h1>
        <p class="text-body-secondary mb-4">
            {{ $store ? __('Buyers see this name and logo on your store and PO pages.') : __('Give your store a name before you open your first PO.') }}
        </p>

        @if ($store)
            <p class="text-body-secondary mb-4">
                {{ __('Your store page:') }}
                <a href="{{ route('stores.public', $store) }}" class="link-tap text-break" target="_blank">{{ route('stores.public', $store) }}</a>
            </p>
        @endif

        @if (session('status'))
            <x-notice icon="check-circle" :heading="session('status')" class="mb-4" />
        @endif

        <form method="POST" action="{{ route('store.update') }}" enctype="multipart/form-data" class="vstack gap-4">
            @csrf
            @method('PUT')

            <x-input name="name" :label="__('Store name')" :value="old('name', $store?->name)" required autofocus />

            <x-input
                name="slug"
                :label="__('Store link')"
                :hint="$store
                    ? __('Your store page is at :url. Links you already shared keep working if you change it.', ['url' => route('stores.public', $store)])
                    : __('Lowercase letters, numbers, and hyphens. Leave it empty to use the store name.')"
                :value="old('slug', $store?->slug)"
            />

            <div class="d-flex align-items-end gap-3">
                @if ($store?->logoUrl())
                    <img src="{{ $store->logoUrl() }}" alt="{{ __('Current logo') }}" class="thumb">
                @endif

                <x-file-input name="logo" accept="image/jpeg,image/png,image/webp" :label="__('Logo')" :hint="__('JPG, PNG, or WebP, up to 2 MB.')" />
            </div>

            <button type="submit" class="btn btn-primary" data-test="save-store-button">
                {{ $store ? __('Save') : __('Create store') }}
            </button>
        </form>
    </div>
</x-layouts::app>
