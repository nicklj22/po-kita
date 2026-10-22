<x-layouts::app :title="__('Store profile')">
    <div class="w-full max-w-lg">
        <flux:heading size="xl" level="1">{{ $store ? __('Store profile') : __('Set up your store') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">
            {{ $store ? __('Buyers see this name and logo on your store and PO pages.') : __('Give your store a name before you open your first PO.') }}
        </flux:subheading>

        @if ($store)
            <flux:text class="mb-6">
                {{ __('Your store page:') }}
                <flux:link :href="route('stores.public', $store)" target="_blank" class="inline-flex min-h-11 items-center break-all">{{ route('stores.public', $store) }}</flux:link>
            </flux:text>
        @endif

        @if (session('status'))
            <flux:callout icon="check-circle" :heading="session('status')" class="mb-6" />
        @endif

        <form method="POST" action="{{ route('store.update') }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')

            <flux:input name="name" :label="__('Store name')" :value="old('name', $store?->name)" required autofocus />

            <flux:input
                name="slug"
                :label="__('Store link')"
                :description="$store
                    ? __('Your store page is at :url. Changing it breaks links you already shared.', ['url' => route('stores.public', $store)])
                    : __('Lowercase letters, numbers, and hyphens. Leave it empty to use the store name.')"
                :value="old('slug', $store?->slug)"
            />

            <div class="flex items-end gap-4">
                @if ($store?->logoUrl())
                    <img src="{{ $store->logoUrl() }}" alt="{{ __('Current logo') }}" class="size-16 shrink-0 rounded-lg object-cover">
                @endif

                <x-file-input name="logo" accept="image/jpeg,image/png,image/webp" :label="__('Logo')" :description="__('JPG, PNG, or WebP, up to 2 MB.')" />
            </div>

            <flux:button variant="primary" type="submit" class="h-11!" data-test="save-store-button">
                {{ $store ? __('Save') : __('Create store') }}
            </flux:button>
        </form>
    </div>
</x-layouts::app>
