<x-layouts::app :title="__('Add product')">
    <div class="col-lg-8 col-xl-6">
        <h1>{{ __('Add product') }}</h1>
        <p class="text-body-secondary mb-4">{{ $batch->title }}</p>

        @include('products.form', ['product' => null])
    </div>
</x-layouts::app>
