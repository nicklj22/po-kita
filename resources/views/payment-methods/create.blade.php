<x-layouts::app :title="__('Add payment account')">
    <div class="col-lg-8 col-xl-6">
        <h1>{{ __('Add payment account') }}</h1>
        <p class="text-body-secondary mb-4">{{ __('Buyers who pay by transfer send their money here.') }}</p>

        @include('payment-methods.form', ['paymentMethod' => null])
    </div>
</x-layouts::app>
