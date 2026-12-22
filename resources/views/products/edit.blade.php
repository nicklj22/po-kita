<x-layouts::app :title="__('Edit product')">
    <div class="col-lg-8 col-xl-6">
        <h1>{{ __('Edit product') }}</h1>
        <p class="text-body-secondary mb-4">{{ __('Orders already placed keep the name and price they were placed with.') }}</p>

        @include('products.form')
    </div>
</x-layouts::app>
