<x-layouts::app :title="__('Edit product')">
    <div class="w-full max-w-lg">
        <flux:heading size="xl" level="1">{{ __('Edit product') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ __('Orders already placed keep the name and price they were placed with.') }}</flux:subheading>

        @include('products.form')
    </div>
</x-layouts::app>
