<x-layouts::app :title="__('Add product')">
    <div class="w-full max-w-lg">
        <flux:heading size="xl" level="1">{{ __('Add product') }}</flux:heading>
        <flux:subheading size="lg" class="mb-6">{{ $batch->title }}</flux:subheading>

        @include('products.form', ['product' => null])
    </div>
</x-layouts::app>
